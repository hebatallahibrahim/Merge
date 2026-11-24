<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Engineering\Models\FieldFormRecord;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Project\Actions\AdvanceProjectStage;
use App\Domain\Project\Actions\RaiseProjectIssue;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\StageDuration;
use App\Domain\Project\Models\WellType;
use App\Domain\Project\States\Inauguration;
use App\Domain\Project\Support\ProjectTimeline;
use App\Domain\Project\Support\WorkStatus;
use App\Enums\UserRole;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Work status kept apart from the stage, named owners and a next action,
 * and target dates with due-soon and overdue alerts (the client's
 * workbook of 19 November 2026).
 */
class WorkStatusAndTimelineTest extends TestCase
{
    use RefreshDatabase;

    private User $operations;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class, StageDeliverableSeeder::class]);

        $this->operations = User::factory()->create(['role' => UserRole::Operations]);
        $this->actingAs($this->operations);
    }

    private function project(string $status = 'construction', array $attributes = []): Project
    {
        $project = Project::create([
            'project_id' => 'P-IH-WSH-2026-0'.random_int(1000, 9999),
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'country_id' => Country::where('iso_code', 'PK')->value('id'),
            'status' => $status,
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
            ...$attributes,
        ]);

        app(InitialiseEngineeringStages::class)->handle($project);

        return $project->refresh();
    }

    public function test_work_status_follows_the_record(): void
    {
        $project = $this->project();
        $this->assertSame(WorkStatus::InProgress, WorkStatus::of($project));

        $project->update(['next_action' => 'Send the casing record', 'next_action_owner_id' => $this->operations->id]);
        $this->assertSame(WorkStatus::PendingAction, WorkStatus::of($project));

        $project->engineeringStages()->first()->update(['status' => ProjectEngineeringStage::SUBMITTED]);
        $this->assertSame(WorkStatus::PendingApproval, WorkStatus::of($project));

        app(RaiseProjectIssue::class)->handle($project, [
            'category' => 'construction', 'priority' => 'high', 'description' => 'Tank stand cracked.', 'blocks_progress' => true,
            'owner_id' => $this->operations->id, 'target_date' => today()->addWeek()->toDateString(),
        ]);
        $this->assertSame(WorkStatus::OnHold, WorkStatus::of($project));

        $this->assertSame(WorkStatus::Completed, WorkStatus::of($this->project('inauguration')));
        $this->assertSame(WorkStatus::Closed, WorkStatus::of($this->project('closed')));
        $this->assertSame(WorkStatus::Cancelled, WorkStatus::of($this->project('cancelled')));
        $this->assertSame(WorkStatus::Archived, WorkStatus::of($this->project('closed', ['archived_at' => now()])));
    }

    public function test_a_field_form_waiting_for_its_check_is_pending_approval(): void
    {
        $project = $this->project();

        FieldFormRecord::create([
            'project_id' => $project->id, 'form_code' => 'E08', 'form_revision' => '03', 'record_no' => 1,
            'status' => FieldFormRecord::SUBMITTED, 'data' => ['sample_id' => 'S1'],
        ]);

        $this->assertSame(WorkStatus::PendingApproval, WorkStatus::of($project));
    }

    public function test_the_most_specific_stage_duration_sets_the_target(): void
    {
        $pakistan = Country::where('iso_code', 'PK')->value('id');
        $solar = WellType::where('slug', 'solar-well')->value('id');

        StageDuration::create(['stage' => 'construction', 'days' => 60]);
        StageDuration::create(['stage' => 'construction', 'well_type_id' => $solar, 'days' => 45]);
        StageDuration::create(['stage' => 'construction', 'country_id' => $pakistan, 'well_type_id' => $solar, 'days' => 30]);

        $this->assertSame(30, ProjectTimeline::durationFor($this->project()));
        $this->assertSame(45, ProjectTimeline::durationFor($this->project(attributes: ['country_id' => Country::where('iso_code', '!=', 'PK')->value('id')])));
        $this->assertSame(60, ProjectTimeline::durationFor($this->project(attributes: [
            'country_id' => Country::where('iso_code', '!=', 'PK')->value('id'),
            'well_type_id' => WellType::where('slug', '!=', 'solar-well')->value('id'),
        ])));
        $this->assertNull(ProjectTimeline::durationFor($this->project('drilling')));
    }

    public function test_the_target_runs_from_when_the_stage_began_and_can_be_set_by_hand(): void
    {
        StageDuration::create(['stage' => 'inauguration', 'days' => 10]);

        $this->travelTo(now()->subDays(20));
        $project = $this->project();
        app(AdvanceProjectStage::class)->handle($project, Inauguration::class);
        $this->travelBack();

        $project->refresh();
        $this->assertSame(today()->subDays(10)->toDateString(), ProjectTimeline::targetDate($project)->toDateString());
        $this->assertTrue(ProjectTimeline::isOverdue($project));

        $project->update(['stage_target_date' => today()->addDays(3)->toDateString()]);
        $this->assertFalse(ProjectTimeline::isOverdue($project->refresh()));
        $this->assertTrue(ProjectTimeline::isDueSoon($project));

        // A finished well has no target.
        $this->assertNull(ProjectTimeline::targetDate($this->project('closed')));
    }

    public function test_the_daily_alert_tells_the_owner_of_whatever_is_late(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Operations]);
        $actionOwner = User::factory()->create(['role' => UserRole::Engineering]);

        $late = $this->project(attributes: [
            'project_owner_id' => $owner->id,
            'stage_target_date' => today()->subDay()->toDateString(),
            'next_action' => 'Collect the pump curve',
            'next_action_owner_id' => $actionOwner->id,
            'next_action_due' => today()->subDays(2)->toDateString(),
        ]);

        app(RaiseProjectIssue::class)->handle($late, [
            'category' => 'permit', 'priority' => 'low', 'description' => 'Renewal pending.',
            'owner_id' => $actionOwner->id, 'target_date' => today()->subDay()->toDateString(),
        ]);
        $actionOwner->notifications()->delete();

        // On time, archived or finished wells raise nothing.
        $this->project(attributes: ['project_owner_id' => $owner->id, 'stage_target_date' => today()->addMonth()->toDateString()]);
        $this->project('closed', ['project_owner_id' => $owner->id, 'stage_target_date' => today()->subYear()->toDateString()]);

        $this->artisan('wms:due-alerts')->assertSuccessful();

        $this->assertSame(1, $owner->notifications()->count());
        $this->assertSame(2, $actionOwner->notifications()->count());
    }

    public function test_an_unowned_late_well_is_reported_to_operations(): void
    {
        $this->project(attributes: ['stage_target_date' => today()->subDay()->toDateString()]);
        $someoneInOperations = User::factory()->create(['role' => UserRole::Operations]);

        $this->artisan('wms:due-alerts')->assertSuccessful();

        $this->assertSame(1, $someoneInOperations->notifications()->count());
    }

    public function test_owners_and_the_next_action_are_set_on_the_project_form(): void
    {
        // Still being placed, so its district can be set here; once contracted
        // the place is fixed and changes go through a change request.
        $project = $this->project('country_assigned');
        $engineer = User::factory()->create(['role' => UserRole::Engineering]);

        Livewire::test(EditProject::class, ['record' => $project->getRouteKey()])
            ->fillForm([
                'district' => 'Tharparkar',
                'project_owner_id' => $this->operations->id,
                'engineer_id' => $engineer->id,
                'contractor_name' => 'Indus Drilling Co.',
                'next_action' => 'Book the pumping test',
                'next_action_owner_id' => $engineer->id,
                'next_action_due' => today()->addWeek()->toDateString(),
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $project->refresh();
        $this->assertSame('Tharparkar', $project->district);
        $this->assertSame($engineer->id, $project->engineer_id);
        $this->assertSame(WorkStatus::PendingAction, WorkStatus::of($project));
    }
}

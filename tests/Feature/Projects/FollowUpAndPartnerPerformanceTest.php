<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Implementer\Support\PartnerScorecard;
use App\Domain\Project\Actions\CloseProject;
use App\Domain\Project\Actions\RaiseProjectIssue;
use App\Domain\Project\Actions\RecordFollowUp;
use App\Domain\Project\Actions\ScheduleFollowUps;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Enums\UserRole;
use App\Filament\Resources\Implementers\Widgets\PartnerPerformance;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\RelationManagers\FollowUpsRelationManager;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Post-handover follow-up and partner performance (the client's workbook
 * of 19 November 2026): visits booked when a well closes, what they find,
 * and indicators per partner without ranking partners against each other.
 */
class FollowUpAndPartnerPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private Implementer $partner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class, StageDeliverableSeeder::class]);
        $this->actingAs(User::factory()->create(['role' => UserRole::Operations]));

        $this->partner = Implementer::where('name', 'Help In Need')->firstOrFail();
    }

    private function project(string $status = 'inauguration', array $attributes = []): Project
    {
        $project = Project::create([
            'project_id' => 'P-IH-WSH-2026-0'.random_int(1000, 9999),
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'country_id' => Country::where('iso_code', 'PK')->value('id'),
            'implementer_id' => $this->partner->id,
            'status' => $status,
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
            ...$attributes,
        ]);

        app(InitialiseEngineeringStages::class)->handle($project);

        return $project->refresh();
    }

    private function closed(): Project
    {
        $project = $this->project(attributes: ['completed_at' => '2026-11-01']);
        $project->engineeringStages()->update(['status' => ProjectEngineeringStage::APPROVED]);

        return app(CloseProject::class)->handle($project->refresh());
    }

    public function test_closing_a_well_books_its_follow_up_visits_from_handover(): void
    {
        $project = $this->closed();

        $this->assertSame(['2027-05-01', '2027-11-01'], $project->followUps->map(fn ($f) => $f->due_date->toDateString())->all());

        // Closing does not book them twice.
        app(ScheduleFollowUps::class)->handle($project);
        $this->assertSame(2, $project->followUps()->count());
    }

    public function test_a_well_not_fully_working_needs_its_repair_action(): void
    {
        $visit = $this->closed()->followUps()->first();

        try {
            app(RecordFollowUp::class)->handle($visit, ['operational_status' => 'not_operational']);
            $this->fail('A broken well was recorded with no repair action.');
        } catch (InvalidProjectTransition) {
            $this->assertNull($visit->refresh()->operational_status);
        }

        app(RecordFollowUp::class)->handle($visit, [
            'operational_status' => 'not_operational',
            'repair_action' => 'Partner to replace the solar controller by 15 June.',
            'maintenance_contact' => 'Village water committee',
        ]);

        $this->assertTrue($visit->refresh()->isDone());
    }

    public function test_follow_up_carries_on_after_the_well_is_archived(): void
    {
        $project = $this->closed();
        $project->forceFill(['archived_at' => now()])->save();

        Livewire::test(FollowUpsRelationManager::class, ['ownerRecord' => $project->refresh(), 'pageClass' => ViewProject::class])
            ->callTableAction('record', $project->followUps()->first(), data: ['operational_status' => 'operational'])
            ->assertHasNoTableActionErrors();

        $this->assertSame('operational', $project->followUps()->first()->operational_status);
    }

    public function test_an_overdue_visit_is_alerted(): void
    {
        // Made after closing, so the closing notice is not counted.
        $project = $this->closed();
        $owner = User::factory()->create(['role' => UserRole::Operations]);
        $project->forceFill(['project_owner_id' => $owner->id])->save();
        $project->followUps()->first()->update(['due_date' => today()->subDay()]);

        $this->artisan('wms:due-alerts')->assertSuccessful();

        $this->assertSame(1, $owner->notifications()->count());
    }

    public function test_the_scorecard_counts_what_each_indicator_says(): void
    {
        $a = $this->closed();
        app(RecordFollowUp::class)->handle($a->followUps()->first(), ['operational_status' => 'operational']);
        app(RecordFollowUp::class)->handle($a->followUps()->skip(1)->first(), ['operational_status' => 'partly_operational', 'repair_action' => 'Fix tap']);

        $b = $this->project('construction', ['stage_target_date' => today()->subWeek()->toDateString()]);
        $b->engineeringStages()->first()->update(['status' => ProjectEngineeringStage::REJECTED, 'rejection_reason' => 'Photos missing']);
        app(RaiseProjectIssue::class)->handle($b, ['category' => 'partner_delay', 'priority' => 'high', 'description' => 'Rig late by 3 weeks.']);

        $rows = collect(PartnerScorecard::for($this->partner))->keyBy('label');

        $this->assertSame('2', $rows['Wells']['value']);
        $this->assertSame('1', $rows['Active wells past their stage target']['value']);
        $this->assertSame('1', $rows['Delay issues raised']['value']);
        $this->assertSame('50%', $rows['Wells operational at follow-up']['value']);
        $this->assertSame('1 of 2 visits that assessed the well', $rows['Wells operational at follow-up']['basis']);
    }

    public function test_the_partner_page_shows_performance_to_the_charity_only(): void
    {
        Livewire::test(PartnerPerformance::class, ['record' => $this->partner])
            ->assertSee('Performance')
            ->assertSee('Not a ranking')
            ->assertSee('Wells operational at follow-up');

        $this->assertTrue(PartnerPerformance::canView());
        $this->actingAs(User::factory()->create(['role' => UserRole::Partner, 'implementer_id' => $this->partner->id]));
        $this->assertFalse(PartnerPerformance::canView());

        $this->assertFalse(FollowUpsRelationManager::canViewForRecord($this->project(), ViewProject::class));
    }
}

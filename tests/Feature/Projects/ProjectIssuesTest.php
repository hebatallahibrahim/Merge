<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Project\Actions\AdvanceProjectStage;
use App\Domain\Project\Actions\CancelProject;
use App\Domain\Project\Actions\EscalateProjectIssue;
use App\Domain\Project\Actions\LiftProjectHold;
use App\Domain\Project\Actions\RaiseProjectIssue;
use App\Domain\Project\Actions\ResolveProjectIssue;
use App\Domain\Project\Actions\VerifyProjectIssue;
use App\Domain\Project\Actions\WorkProjectIssue;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\ProjectIssue;
use App\Domain\Project\Models\WellType;
use App\Domain\Project\States\Inauguration;
use App\Domain\Project\Support\IssueRegister;
use App\Enums\UserRole;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\RelationManagers\IssuesRelationManager;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The issues and blockers register (the client's workbook of 19 November
 * 2026): one register in place of the five hold-management step sets,
 * with owner, plan, escalation and a verified resolution. A blocker puts
 * the well On Hold until then.
 */
class ProjectIssuesTest extends TestCase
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

    private function project(string $status = 'construction'): Project
    {
        $project = Project::create([
            'project_id' => 'P-IH-WSH-2026-0'.random_int(1000, 9999),
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'country_id' => Country::where('iso_code', 'PK')->value('id'),
            'status' => $status,
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
        ]);

        app(InitialiseEngineeringStages::class)->handle($project);

        return $project->refresh();
    }

    private function raise(Project $project, bool $blocks = true, array $extra = []): ProjectIssue
    {
        return app(RaiseProjectIssue::class)->handle($project, [
            'category' => 'permit',
            'priority' => 'high',
            'description' => 'Water-rights permit not yet issued by the district office.',
            'blocks_progress' => $blocks,
            // A blocker needs an owner and a target date.
            'owner_id' => $this->operations->id,
            'target_date' => today()->addWeek()->toDateString(),
            ...$extra,
        ]);
    }

    public function test_an_issue_gets_a_system_reference_and_the_phase_it_was_raised_in(): void
    {
        $project = $this->project();

        $first = $this->raise($project, false);
        $second = $this->raise($this->project('contracted'), false);

        $this->assertSame(sprintf('ISS-%05d', $first->id), $first->reference);
        $this->assertNotSame($first->reference, $second->reference);
        $this->assertSame('construction', $first->phase);
        $this->assertSame('contracted', $second->phase);
        $this->assertSame(ProjectIssue::OPEN, $first->status);
        $this->assertSame($this->operations->id, $first->opened_by);
    }

    public function test_an_incomplete_issue_is_refused(): void
    {
        $this->expectException(InvalidProjectTransition::class);

        app(RaiseProjectIssue::class)->handle($this->project(), [
            'category' => 'not-a-category',
            'priority' => 'high',
            'description' => 'x',
        ]);
    }

    public function test_a_blocker_holds_the_stage_until_it_is_verified(): void
    {
        $project = $this->project();
        $issue = $this->raise($project);

        $this->assertTrue(IssueRegister::holdsProject($project));

        try {
            app(AdvanceProjectStage::class)->handle($project, Inauguration::class);
            $this->fail('A held well moved on.');
        } catch (InvalidProjectTransition $e) {
            $this->assertStringContainsString('On Hold', $e->getMessage());
            $this->assertStringContainsString($issue->reference, $e->getMessage());
        }

        // Resolved but not yet verified: still held.
        app(ResolveProjectIssue::class)->handle($issue, 'Permit issued, ref WR-2026-118.');
        $this->assertTrue(IssueRegister::holdsProject($project->refresh()));

        app(VerifyProjectIssue::class)->handle($issue->refresh(), $this->operations, true);

        $this->assertSame(ProjectIssue::CLOSED, $issue->refresh()->status);
        $this->assertFalse(IssueRegister::holdsProject($project->refresh()));

        app(AdvanceProjectStage::class)->handle($project, Inauguration::class);
        $this->assertSame('inauguration', $project->refresh()->status::getMorphClass());
    }

    public function test_a_hold_never_stops_a_cancellation(): void
    {
        $project = $this->project();
        $this->raise($project);

        app(CancelProject::class)->handle($project, 'Donor withdrew the gift.');

        $this->assertSame('cancelled', $project->refresh()->status::getMorphClass());
    }

    public function test_an_issue_that_does_not_block_holds_nothing(): void
    {
        $project = $this->project();
        $this->raise($project, false);

        $this->assertFalse(IssueRegister::holdsProject($project));
        app(AdvanceProjectStage::class)->handle($project, Inauguration::class);
        $this->assertSame('inauguration', $project->refresh()->status::getMorphClass());
    }

    public function test_a_hold_can_be_lifted_by_a_recorded_exception(): void
    {
        $project = $this->project();
        $issue = $this->raise($project);
        $engineer = User::factory()->create(['role' => UserRole::Engineering]);

        // Engineering verifies fixes but does not let a held well move on.
        $this->assertFalse(IssueRegister::mayLiftHold($engineer));

        try {
            app(LiftProjectHold::class)->handle($issue, $this->operations, ' ');
            $this->fail('A hold was lifted without a reason.');
        } catch (InvalidProjectTransition) {
            $this->assertTrue($issue->refresh()->isHolding());
        }

        app(LiftProjectHold::class)->handle($issue, $this->operations, 'Authority confirmed in writing that drilling may start.');

        $issue->refresh();
        $this->assertFalse($issue->isHolding());
        // The issue itself is still open and still to be worked.
        $this->assertTrue($issue->isUnresolved());
        $this->assertSame($this->operations->id, $issue->hold_lifted_by);

        app(AdvanceProjectStage::class)->handle($project, Inauguration::class);
        $this->assertSame('inauguration', $project->refresh()->status::getMorphClass());
    }

    public function test_a_fix_that_does_not_hold_up_goes_back_to_work(): void
    {
        $issue = $this->raise($this->project());
        app(ResolveProjectIssue::class)->handle($issue, 'Called the office.');

        app(VerifyProjectIssue::class)->handle($issue->refresh(), $this->operations, false, 'The office has not issued anything yet.');

        $issue->refresh();
        $this->assertSame(ProjectIssue::IN_PROGRESS, $issue->status);
        $this->assertNull($issue->resolved_at);
        $this->assertStringContainsString('The office has not issued anything yet.', $issue->action_plan);
        $this->assertTrue($issue->isHolding());
    }

    public function test_a_viewer_or_finance_cannot_verify_a_fix(): void
    {
        $issue = $this->raise($this->project());
        app(ResolveProjectIssue::class)->handle($issue, 'Done.');

        $this->expectException(InvalidProjectTransition::class);
        app(VerifyProjectIssue::class)->handle($issue->refresh(), User::factory()->create(['role' => UserRole::Finance]), true);
    }

    public function test_owner_and_escalation_are_recorded_and_told(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Engineering]);
        $manager = User::factory()->create(['role' => UserRole::Administrator]);

        $issue = $this->raise($this->project(), extra: ['owner_id' => $owner->id, 'target_date' => today()->subDay()->toDateString()]);

        $this->assertTrue($issue->isOverdue());
        $this->assertSame(1, $owner->notifications()->count());

        app(WorkProjectIssue::class)->handle($issue, ['status' => ProjectIssue::WAITING, 'action_plan' => 'Waiting on the district office.']);
        $this->assertSame(ProjectIssue::WAITING, $issue->refresh()->status);

        app(EscalateProjectIssue::class)->handle($issue, $manager);
        app(EscalateProjectIssue::class)->handle($issue->refresh(), $owner);

        $issue->refresh();
        $this->assertSame(2, $issue->escalation_level);
        $this->assertSame($owner->id, $issue->escalated_to);
        $this->assertNotNull($issue->escalated_at);
        $this->assertSame(1, $manager->notifications()->count());
    }

    public function test_an_archived_well_takes_no_new_issues(): void
    {
        $project = $this->project('closed');
        $project->forceFill(['archived_at' => now()])->save();

        $this->expectException(InvalidProjectTransition::class);
        $this->raise($project);
    }

    public function test_the_issues_tab_raises_and_verifies(): void
    {
        $project = $this->project();

        Livewire::test(IssuesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->callAction(TestAction::make('raise')->table(), data: [
                'category' => 'site_access',
                'priority' => 'critical',
                'description' => 'Landowner has closed the access road.',
                'blocks_progress' => true,
                'owner_id' => $this->operations->id,
                'target_date' => today()->addWeek()->toDateString(),
            ])
            ->assertHasNoActionErrors();

        $issue = ProjectIssue::firstOrFail();
        $this->assertTrue($issue->isHolding());

        Livewire::test(IssuesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->callTableAction('resolve', $issue, data: ['resolution' => 'Access agreed with the landowner in writing.'])
            ->callTableAction('verify', $issue->refresh(), data: ['fixed' => true]);

        $this->assertSame(ProjectIssue::CLOSED, $issue->refresh()->status);
    }

    public function test_partners_and_viewers_do_not_work_the_register(): void
    {
        $project = $this->project();

        $this->actingAs(User::factory()->create(['role' => UserRole::Viewer]));
        Livewire::test(IssuesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->assertActionHidden(TestAction::make('raise')->table());

        $this->actingAs(User::factory()->create(['role' => UserRole::Partner]));
        $this->assertFalse(IssuesRelationManager::canViewForRecord($project, ViewProject::class));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Project\Actions\ArchiveProject;
use App\Domain\Project\Actions\ReopenArchivedProject;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\ProjectArchiveEvent;
use App\Domain\Project\Models\WellType;
use App\Domain\Project\Support\ArchiveChecklist;
use App\Enums\UserRole;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\Projects\RelationManagers\EngineeringStagesRelationManager;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Archive with controlled reopen (the client's workbook of 19 November
 * 2026): a finished well is archived against a checklist, its record is
 * then locked, and only an authorised person can reopen it, with a reason
 * that goes on the log.
 */
class ProjectArchiveTest extends TestCase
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

    private function project(string $status = 'closed'): Project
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

    /** Every stage signed off, as a fully delivered well would be. */
    private function delivered(): Project
    {
        $project = $this->project();
        $project->engineeringStages()->update(['status' => ProjectEngineeringStage::APPROVED]);
        $this->reconcile($project);

        return $project->refresh();
    }

    private function reconcile(Project $project): void
    {
        $project->reconciliations()->create(['figures' => [], 'reconciled_at' => now()]);
    }

    private function allConfirmed(Project $project): array
    {
        return array_keys(ArchiveChecklist::confirmations($project));
    }

    public function test_a_complete_closed_well_is_archived_and_logged(): void
    {
        $project = $this->delivered();

        $this->assertSame([], ArchiveChecklist::gaps($project, $this->allConfirmed($project)));

        app(ArchiveProject::class)->handle($project, $this->allConfirmed($project));

        $project->refresh();
        $this->assertTrue($project->isArchived());
        $this->assertSame($this->operations->id, $project->archived_by);
        // The stage does not move: an archived well is still a closed well.
        $this->assertSame('closed', $project->status::getMorphClass());

        $event = $project->archiveEvents()->firstOrFail();
        $this->assertSame(ProjectArchiveEvent::ARCHIVED, $event->action);
        $this->assertSame([], $event->checklist['gaps']);
    }

    public function test_only_a_finished_well_can_be_archived(): void
    {
        $project = $this->project('drilling');

        $this->expectException(InvalidProjectTransition::class);
        app(ArchiveProject::class)->handle($project, $this->allConfirmed($project), 'Exception');
    }

    public function test_missing_records_need_a_written_exception(): void
    {
        // Closed, but technical acceptance and handover were never signed off.
        $project = $this->project();
        $gaps = ArchiveChecklist::gaps($project, []);

        $this->assertNotEmpty($gaps);
        $this->assertTrue(collect($gaps)->contains(fn (string $g): bool => str_contains($g, 'Technical acceptance')));
        $this->assertTrue(collect($gaps)->contains(fn (string $g): bool => str_contains($g, 'final project report')));
        $this->assertTrue(collect($gaps)->contains(fn (string $g): bool => str_contains($g, 'Financial reconciliation')));

        try {
            app(ArchiveProject::class)->handle($project, [], '   ');
            $this->fail('An incomplete record was archived without an exception.');
        } catch (InvalidProjectTransition $e) {
            $this->assertStringContainsString('not complete', $e->getMessage());
            $this->assertFalse($project->refresh()->isArchived());
        }

        app(ArchiveProject::class)->handle($project, [], 'Handover certificate lost in the flood; confirmed by phone.');

        $event = $project->refresh()->archiveEvents()->firstOrFail();
        $this->assertTrue($project->isArchived());
        $this->assertSame('Handover certificate lost in the flood; confirmed by phone.', $event->note);
        $this->assertNotEmpty($event->checklist['gaps']);
    }

    public function test_a_cancelled_well_is_asked_only_what_still_applies(): void
    {
        $project = $this->project('cancelled');

        // Nothing to confirm by hand, but the money still has to be reconciled.
        $this->assertSame([], ArchiveChecklist::confirmations($project));
        $this->assertSame(['Financial reconciliation (The final reconciliation is not approved yet: Pending Reconciliation.)'], ArchiveChecklist::gaps($project, []));

        $this->reconcile($project);
        $this->assertSame([], ArchiveChecklist::gaps($project, []));

        app(ArchiveProject::class)->handle($project, []);
        $this->assertTrue($project->refresh()->isArchived());
    }

    public function test_an_archived_well_is_locked_for_every_role(): void
    {
        $project = $this->delivered();
        app(ArchiveProject::class)->handle($project, $this->allConfirmed($project));
        $project->refresh();

        $admin = User::factory()->create(['role' => UserRole::Administrator]);

        foreach (['update', 'delete', 'manageLifecycle', 'approveEngineering', 'recordPayment', 'submitEvidence', 'archive'] as $ability) {
            $this->assertFalse($admin->can($ability, $project), "An Administrator could still {$ability} an archived well.");
        }

        // Reading stays open.
        $this->assertTrue($admin->can('view', $project));
        $this->assertTrue(User::factory()->create(['role' => UserRole::Viewer])->can('view', $project));
    }

    public function test_reopening_is_for_an_administrator_with_a_reason_and_is_logged(): void
    {
        $project = $this->delivered();
        app(ArchiveProject::class)->handle($project, $this->allConfirmed($project));
        $project->refresh();

        // Operations archived it, but may not reopen it.
        $this->assertFalse($this->operations->can('reopenArchive', $project));

        try {
            app(ReopenArchivedProject::class)->handle($project, $this->operations, 'Typo in the depth');
            $this->fail('Operations reopened an archived well.');
        } catch (InvalidProjectTransition) {
            $this->assertTrue($project->refresh()->isArchived());
        }

        $admin = User::factory()->create(['role' => UserRole::Administrator]);
        $this->assertTrue($admin->can('reopenArchive', $project));

        try {
            app(ReopenArchivedProject::class)->handle($project, $admin, '');
            $this->fail('A well was reopened without a reason.');
        } catch (InvalidProjectTransition) {
            $this->assertTrue($project->refresh()->isArchived());
        }

        app(ReopenArchivedProject::class)->handle($project, $admin, 'Final depth was entered as 8 m instead of 80 m.');

        $project->refresh();
        $this->assertFalse($project->isArchived());
        $this->assertNull($project->archived_by);
        $this->assertTrue($admin->can('update', $project));

        $latest = $project->archiveEvents()->firstOrFail();
        $this->assertSame(ProjectArchiveEvent::REOPENED, $latest->action);
        $this->assertSame($admin->id, $latest->user_id);
        $this->assertSame(2, $project->archiveEvents()->count());

        // And it can be archived again.
        app(ArchiveProject::class)->handle($project, $this->allConfirmed($project));
        $this->assertTrue($project->refresh()->isArchived());
        $this->assertSame(3, $project->archiveEvents()->count());
    }

    public function test_the_project_page_archives_and_then_hides_the_change_buttons(): void
    {
        $project = $this->delivered();

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->assertActionVisible('archive')
            ->callAction('archive', data: ['confirmed' => $this->allConfirmed($project)])
            ->assertHasNoActionErrors();

        $project->refresh();
        $this->assertTrue($project->isArchived());

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->assertActionHidden('archive')
            ->assertActionHidden('reopenArchive')
            ->assertSee('The record is locked');

        Livewire::test(DocumentsRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->assertActionHidden(TestAction::make('create')->table());

        $stage = $project->engineeringStages()->firstOrFail();
        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->assertTableActionHidden('approve', $stage);

        $this->actingAs(User::factory()->create(['role' => UserRole::Administrator]));

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->assertActionVisible('reopenArchive')
            ->callAction('reopenArchive', data: ['reason' => 'Amend the handover date.'])
            ->assertHasNoActionErrors();

        $this->assertFalse($project->refresh()->isArchived());
    }
}

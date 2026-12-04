<?php

declare(strict_types=1);

namespace Tests\Feature\Lifecycle;

use App\Domain\Contract\Models\Contract;
use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Lifecycle\Actions\TickLifecycleStep;
use App\Domain\Lifecycle\Exceptions\LifecycleRefused;
use App\Domain\Lifecycle\Models\ProjectLifecycleEvent;
use App\Domain\Lifecycle\Models\ProjectLifecycleStep;
use App\Domain\Lifecycle\Support\LifecyclePhase;
use App\Domain\Lifecycle\Support\LifecycleSubPhase;
use App\Domain\Lifecycle\Support\LifecycleTracker;
use App\Domain\Lifecycle\Support\StepStatus;
use App\Domain\Lifecycle\Support\WaterWellSteps;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\ProjectIssue;
use App\Domain\Project\Models\WellType;
use App\Enums\UserRole;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\RelationManagers\LifecycleRelationManager;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The Unified Program Lifecycle Structure (client requirement, 1 December
 * 2026): Main Phase → Sub-Phase → Step, kept up to date from what is
 * recorded, with a history of every change.
 */
class LifecycleTrackingTest extends TestCase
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

    private function well(string $status = 'donation_received', array $attributes = []): Project
    {
        $project = Project::create([
            'project_id' => 'P-IH-WSH-2026-0'.random_int(1000, 9999),
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'country_id' => $status === 'donation_received' ? null : Country::where('iso_code', 'PK')->value('id'),
            'status' => $status,
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
            ...$attributes,
        ]);

        app(InitialiseEngineeringStages::class)->handle($project);

        return $project->refresh();
    }

    private function stage(Project $project, EngineeringStage $stage): ProjectEngineeringStage
    {
        return $project->engineeringStages()->where('stage', $stage->value)->firstOrFail();
    }

    private function step(Project $project, string $key): ProjectLifecycleStep
    {
        return $project->lifecycleSteps()->where('step', $key)->firstOrFail();
    }

    public function test_the_catalogue_follows_the_clients_workbook(): void
    {
        $steps = WaterWellSteps::all();

        $this->assertCount(61, $steps);
        $this->assertSame(array_unique(array_map(fn ($s) => $s->key, $steps)), array_map(fn ($s) => $s->key, $steps));
        $this->assertSame('Donation Intake', $steps[0]->label);
        $this->assertSame(LifecycleSubPhase::RegistrationIntake, $steps[0]->subPhase);
        $this->assertSame(LifecyclePhase::PostHandover, end($steps)->phase());

        // Same codes as the CRS, so the programmes compare.
        $this->assertSame('planned', LifecyclePhase::Planning->value);
        $this->assertSame('financial_reconciliation_final_reporting', LifecycleSubPhase::FinancialReconciliationFinalReporting->value);
        $this->assertSame(LifecyclePhase::Ongoing, LifecycleSubPhase::IssuesChangeControl->phase());
    }

    public function test_a_new_well_starts_in_registration_and_moves_with_its_facts(): void
    {
        $project = $this->well();

        $this->assertSame('pre_approval', $project->lifecycle_phase);
        $this->assertSame('ww_location', $project->lifecycle_step);
        $this->assertSame(StepStatus::Completed, $this->step($project, 'ww_donation_intake')->status);

        // Location assigned, then engineering stages 1 and 2 approved: the well moves on by itself.
        $project->update(['status' => 'country_assigned', 'country_id' => Country::where('iso_code', 'PK')->value('id')]);
        $this->assertSame('ww_site_assessment', $project->refresh()->lifecycle_step);

        $this->stage($project, EngineeringStage::ProjectDesign)->update(['status' => ProjectEngineeringStage::IN_PROGRESS]);
        $this->assertSame(StepStatus::InProgress->value, $project->refresh()->lifecycle_step_status);

        foreach ([EngineeringStage::ProjectDesign, EngineeringStage::FieldAssessment] as $s) {
            $this->stage($project, $s)->update(['status' => ProjectEngineeringStage::APPROVED]);
        }

        $project->refresh();
        $this->assertSame(StepStatus::Completed, $this->step($project, 'ww_site_assessment')->status);
        $this->assertNotNull($this->step($project, 'ww_site_assessment')->completed_at);
        $this->assertSame('ww_hydrogeological', $project->lifecycle_step);
    }

    public function test_a_rejected_stage_returns_the_step_and_a_blocker_holds_it(): void
    {
        $project = $this->well('country_assigned');

        $this->stage($project, EngineeringStage::ProjectDesign)->update(['status' => ProjectEngineeringStage::REJECTED]);
        $this->assertSame(StepStatus::Returned->value, $project->refresh()->lifecycle_step_status);

        ProjectIssue::create([
            'project_id' => $project->id, 'reference' => 'ISS-1', 'phase' => 'country_assigned', 'category' => 'permit',
            'priority' => 'high', 'description' => 'Permit office closed', 'blocks_progress' => true,
            'status' => ProjectIssue::OPEN, 'escalation_level' => 0,
        ]);

        $project->refresh();
        $this->assertSame(StepStatus::OnHold->value, $project->lifecycle_step_status);
        $this->assertStringContainsString('Held: Permit', $this->step($project, 'ww_site_assessment')->note);
    }

    public function test_every_change_is_in_the_history_with_who_and_when(): void
    {
        $project = $this->well('country_assigned');
        ProjectLifecycleEvent::query()->delete();

        $this->stage($project, EngineeringStage::ProjectDesign)->update(['status' => ProjectEngineeringStage::IN_PROGRESS]);

        $event = ProjectLifecycleEvent::where('project_id', $project->id)->where('kind', 'step')->where('step', 'ww_site_assessment')->sole();
        $this->assertSame('pending', $event->from_value);
        $this->assertSame('in_progress', $event->to_value);
        $this->assertSame($this->operations->id, $event->user_id);
        $this->assertNotNull($event->occurred_at);
    }

    public function test_a_manual_step_is_ticked_by_its_role_only(): void
    {
        $project = $this->well('implementer_assigned', ['implementer_id' => Implementer::create(['name' => 'Hope', 'is_active' => true])->id]);

        $this->expectExceptionObject(LifecycleRefused::notAuthorised('Operations'));
        try {
            app(TickLifecycleStep::class)->handle($project, 'ww_scope_setup', User::factory()->create(['role' => UserRole::Finance]));
        } finally {
            app(TickLifecycleStep::class)->handle($project, 'ww_scope_setup', $this->operations);
            $step = $this->step($project, 'ww_scope_setup');
            $this->assertSame(StepStatus::Completed, $step->status);
            $this->assertSame($this->operations->id, $step->ticked_by);
        }
    }

    public function test_the_partner_accepting_the_contract_completes_readiness(): void
    {
        $partner = Implementer::create(['name' => 'Hope', 'is_active' => true]);
        $project = $this->well('contracted', ['implementer_id' => $partner->id]);

        $contract = Contract::create(['reference' => 'CON-1', 'project_id' => $project->id, 'implementer_id' => $partner->id, 'contracted_price' => 5000, 'currency' => 'USD']);
        $this->assertSame(StepStatus::InProgress, $this->step($project, 'ww_contract_readiness')->status);

        $contract->update(['accepted_at' => now(), 'accepted_name' => 'Partner']);
        $this->assertSame(StepStatus::Completed, $this->step($project, 'ww_contract_readiness')->status);
    }

    public function test_a_closed_well_from_earlier_records_ends_in_closed_with_unknown_steps_not_recorded(): void
    {
        $project = $this->well('closed');
        app(LifecycleTracker::class)->sync($project, null, backfill: true);

        $project->refresh();
        $this->assertSame('closed', $project->lifecycle_phase);
        $this->assertSame('ww_closure_approval', $project->lifecycle_step);
        $this->assertSame(StepStatus::NotRecorded, $this->step($project, 'ww_site_assessment')->status);
        $this->assertSame(StepStatus::NotRecorded, $this->step($project, 'ww_closure_review')->status);
    }

    public function test_an_archived_well_sits_in_archived(): void
    {
        $project = $this->well('closed');
        $project->forceFill(['archived_at' => now()])->save();

        $this->assertSame('archived', $project->refresh()->lifecycle_phase);
    }

    public function test_the_progress_tab_lists_the_steps_and_ticks_a_manual_one(): void
    {
        $partner = Implementer::create(['name' => 'Hope', 'is_active' => true]);
        $project = $this->well('implementer_assigned', ['implementer_id' => $partner->id]);
        $step = $this->step($project, 'ww_scope_setup');

        Livewire::test(LifecycleRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->assertOk()
            ->assertCanSeeTableRecords([$step])
            ->assertSee('Project Scope & Setup')
            ->callAction(TestAction::make('tick')->table($step))
            ->assertNotified('Step completed');

        $this->assertSame(StepStatus::Completed, $step->refresh()->status);
    }

    public function test_the_list_filters_by_phase_and_step(): void
    {
        $early = $this->well();
        $later = $this->well('drilling');

        Livewire::test(ListProjects::class)
            ->filterTable('lifecycle_phase', ['pre_approval'])
            ->assertCanSeeTableRecords([$early])
            ->assertCanNotSeeTableRecords([$later])
            ->resetTableFilters()
            ->filterTable('lifecycle_step', [$later->refresh()->lifecycle_step])
            ->assertCanSeeTableRecords([$later])
            ->assertCanNotSeeTableRecords([$early]);
    }
}

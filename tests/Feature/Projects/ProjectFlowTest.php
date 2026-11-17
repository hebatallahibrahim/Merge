<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Domain\Contract\Actions\SignContract;
use App\Domain\Contract\Models\Contract;
use App\Domain\Document\Models\ProjectDocument;
use App\Domain\Engineering\Actions\ApproveEngineeringStage;
use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Engineering\Actions\SubmitStageDeliverable;
use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Engineering\Models\StageDeliverableDefinition;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Project\Actions\AdvanceProjectStage;
use App\Domain\Project\Actions\RecordProjectFunding;
use App\Domain\Project\Actions\StartExecution;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\PaymentStatus;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Domain\Project\States\Construction;
use App\Enums\UserRole;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\RelationManagers\EngineeringStagesRelationManager;
use App\Filament\Widgets\ProjectOverview;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A well's path from country to construction, through the three places
 * it used to get stuck: signing the contract, starting execution, and
 * approving an engineering stage.
 */
class ProjectFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private static int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class, StageDeliverableSeeder::class]);

        $this->admin = User::factory()->create(['role' => UserRole::Administrator]);
        $this->actingAs($this->admin);
    }

    /** A gift already placed in Pakistan, paid in full by its donation. */
    private function projectInPakistan(float $received = 1000): Project
    {
        $project = Project::create([
            'project_id' => 'PAK-SW-2026-'.str_pad((string) ++self::$sequence, 4, '0', STR_PAD_LEFT),
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'country_id' => Country::where('iso_code', 'PK')->value('id'),
            'status' => 'country_assigned',
            'payment_status' => 'not_funded',
            'amount_received' => $received,
            'entry_source' => 'gift',
        ]);

        app(InitialiseEngineeringStages::class)->handle($project);

        return $project->refresh();
    }

    private function partner(): Implementer
    {
        return Implementer::where('name', 'Help In Need')->firstOrFail();
    }

    private function stage(Project $project, EngineeringStage $stage): ProjectEngineeringStage
    {
        return $project->engineeringStages()->where('stage', $stage->value)->firstOrFail();
    }

    private function settle(Project $project, EngineeringStage $stage): void
    {
        $this->stage($project, $stage)->forceFill(['status' => ProjectEngineeringStage::APPROVED])->save();
    }

    private function contracted(float $price = 1000, float $received = 1000): Project
    {
        $project = $this->projectInPakistan($received);

        app(SignContract::class)->handle($project, $this->partner(), overridePrice: $price);

        return $project->refresh();
    }

    // ---- 1. Contract partner ---------------------------------------

    public function test_contracting_moves_through_implementer_assigned_to_contracted(): void
    {
        $project = $this->projectInPakistan();

        $contract = app(SignContract::class)->handle($project, $this->partner(), overridePrice: 1000);

        $project->refresh();
        $this->assertSame('contracted', $project->status->getValue());
        $this->assertSame($this->partner()->id, $project->implementer_id);
        $this->assertEquals(1000, $project->contracted_amount);
        $this->assertSame($project->id, $contract->project_id);

        $this->assertSame(
            ['implementer_assigned', 'contracted'],
            $project->statusHistory()->reorder('id')->pluck('to_status')->all(),
        );
    }

    public function test_contracting_recalculates_funding_against_the_contract(): void
    {
        $paidInFull = $this->contracted(price: 1000, received: 1000);
        $this->assertSame(PaymentStatus::FullyFunded, $paidInFull->payment_status);

        $seventyPercent = $this->contracted(price: 1000, received: 700);
        $this->assertSame(PaymentStatus::ReadyForExecution, $seventyPercent->payment_status);

        $half = $this->contracted(price: 1000, received: 500);
        $this->assertSame(PaymentStatus::PartiallyFunded, $half->payment_status);
    }

    public function test_a_partner_not_working_in_the_country_is_refused_and_nothing_changes(): void
    {
        $project = $this->projectInPakistan();
        $westAfrican = Implementer::where('name', 'ALDIAA SOCIETY')->firstOrFail();

        try {
            app(SignContract::class)->handle($project, $westAfrican, overridePrice: 1000);
            $this->fail('Expected the contract to be refused.');
        } catch (InvalidProjectTransition $e) {
            $this->assertStringContainsString('not registered to work in Pakistan', $e->getMessage());
        }

        $this->assertSame('country_assigned', $project->refresh()->status->getValue());
        $this->assertSame(0, Contract::count());
    }

    public function test_no_agreed_rate_and_no_override_leaves_the_project_where_it_was(): void
    {
        $project = $this->projectInPakistan();
        $project->forceFill(['region_id' => null])->save();
        $partner = $this->partner();
        $partner->prices()->delete();

        $this->expectException(InvalidProjectTransition::class);

        try {
            app(SignContract::class)->handle($project, $partner);
        } finally {
            $this->assertSame('country_assigned', $project->refresh()->status->getValue());
            $this->assertNull($project->implementer_id);
        }
    }

    // ---- 2. Start execution ------------------------------------------

    public function test_execution_needs_only_the_gates_before_drilling(): void
    {
        $project = $this->contracted();
        $this->settle($project, EngineeringStage::FeasibilityDecision);
        $this->settle($project, EngineeringStage::PermitsAndApprovals);

        // The post-drilling review is still pending, and that is fine.
        app(StartExecution::class)->handle($project);

        $this->assertSame('drilling', $project->refresh()->status->getValue());
    }

    public function test_execution_names_the_gates_still_open(): void
    {
        $project = $this->contracted();
        $this->settle($project, EngineeringStage::FeasibilityDecision);

        $this->expectException(InvalidProjectTransition::class);
        $this->expectExceptionMessage('Permits & Regulatory Approvals');

        app(StartExecution::class)->handle($project);
    }

    public function test_execution_no_longer_waits_for_seventy_percent_funding(): void
    {
        // The client dropped the funding rule (5 November 2026).
        $project = $this->contracted(price: 1000, received: 100);
        $this->settle($project, EngineeringStage::FeasibilityDecision);
        $this->settle($project, EngineeringStage::PermitsAndApprovals);

        app(StartExecution::class)->handle($project);

        $this->assertSame('drilling', $project->refresh()->status->getValue());
    }

    public function test_construction_waits_for_the_post_drilling_review(): void
    {
        $project = $this->contracted();
        $this->settle($project, EngineeringStage::FeasibilityDecision);
        $this->settle($project, EngineeringStage::PermitsAndApprovals);
        app(StartExecution::class)->handle($project);

        try {
            app(AdvanceProjectStage::class)->handle($project->refresh(), Construction::class);
            $this->fail('Expected construction to wait for the post-drilling review.');
        } catch (InvalidProjectTransition $e) {
            $this->assertStringContainsString('Post-Drilling Technical Review', $e->getMessage());
        }

        $this->settle($project, EngineeringStage::PostDrillingReview);
        app(AdvanceProjectStage::class)->handle($project->refresh(), Construction::class);

        $this->assertSame('construction', $project->refresh()->status->getValue());
    }

    // ---- 3. Approve with deliverables --------------------------------

    public function test_approval_lists_what_is_missing(): void
    {
        $drilling = $this->stage($this->projectInPakistan(), EngineeringStage::DrillingAndCompletion);

        try {
            app(ApproveEngineeringStage::class)->handle($drilling);
            $this->fail('Expected approval to be refused.');
        } catch (InvalidProjectTransition $e) {
            $this->assertStringContainsString('Drilling photographs (0 of 6)', $e->getMessage());
        }
    }

    public function test_handing_in_deliverables_lets_the_stage_be_approved(): void
    {
        $project = $this->projectInPakistan();
        $drilling = $this->stage($project, EngineeringStage::DrillingAndCompletion);

        foreach ($drilling->applicableDefinitions()->where('is_required', true) as $definition) {
            $links = array_map(fn ($i) => "https://drive.example.com/{$definition->id}/{$i}", range(1, $definition->minimum_count));
            app(SubmitStageDeliverable::class)->handle($drilling, $definition, links: $links);
        }

        $this->assertTrue($drilling->refresh()->deliverablesComplete());
        $this->assertSame(ProjectEngineeringStage::IN_PROGRESS, $drilling->status);

        app(ApproveEngineeringStage::class)->handle($drilling);

        $drilling->refresh();
        $this->assertSame(ProjectEngineeringStage::APPROVED, $drilling->status);
        $this->assertSame(0, $drilling->submissions()->where('is_accepted', false)->count());
        $this->assertSame($this->admin->id, $drilling->submissions()->first()->reviewed_by);
    }

    public function test_each_deliverable_is_also_filed_under_documents(): void
    {
        $project = $this->projectInPakistan();
        $drilling = $this->stage($project, EngineeringStage::DrillingAndCompletion);
        $photos = StageDeliverableDefinition::where('name', 'Drilling photographs')->firstOrFail();

        $added = app(SubmitStageDeliverable::class)->handle($drilling, $photos, links: ['https://a.test/1', ' ', 'https://a.test/2']);

        $this->assertSame(2, $added);
        $this->assertSame('2 / 9', $drilling->refresh()->deliverableProgress());
        $this->assertSame(2, ProjectDocument::where('engineering_stage_id', $drilling->id)->where('type', 'photo')->count());
    }

    public function test_a_rejected_deliverable_no_longer_counts(): void
    {
        $project = $this->projectInPakistan();
        $drilling = $this->stage($project, EngineeringStage::DrillingAndCompletion);
        $log = StageDeliverableDefinition::where('name', 'Drilling log')->firstOrFail();

        app(SubmitStageDeliverable::class)->handle($drilling, $log, links: ['https://a.test/log']);
        $this->assertSame('1 / 9', $drilling->refresh()->deliverableProgress());

        $drilling->submissions()->update(['is_accepted' => false, 'reviewed_at' => now()]);

        $this->assertSame('0 / 9', $drilling->refresh()->deliverableProgress());
        $this->assertContains('Drilling log (0 of 1)', $drilling->missingDeliverables());
    }

    public function test_a_deliverable_from_another_stage_is_refused(): void
    {
        $project = $this->projectInPakistan();
        $feasibility = $this->stage($project, EngineeringStage::FeasibilityDecision);
        $photos = StageDeliverableDefinition::where('name', 'Drilling photographs')->firstOrFail();

        $this->expectException(InvalidProjectTransition::class);

        app(SubmitStageDeliverable::class)->handle($feasibility, $photos, links: ['https://a.test/1']);
    }

    // ---- The buttons --------------------------------------------------

    public function test_start_drilling_is_greyed_out_with_the_reason_until_it_can_run(): void
    {
        $project = $this->contracted(price: 1000, received: 100);

        Livewire::test(ListProjects::class)
            ->assertTableActionDisabled('startExecution', $project)
            ->callTableAction('startExecution', $project);

        $this->assertSame('contracted', $project->refresh()->status->getValue());

        // The gates alone; funding no longer holds drilling.
        $this->settle($project, EngineeringStage::FeasibilityDecision);
        $this->settle($project, EngineeringStage::PermitsAndApprovals);

        Livewire::test(ListProjects::class)
            ->assertTableActionEnabled('startExecution', $project->refresh());
    }

    public function test_the_project_page_shows_the_stage_move_once_greyed_out_while_blocked(): void
    {
        $project = $this->contracted(price: 1000, received: 1000);

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->assertSee('Start drilling')
            ->assertSee('2 of 2 things still missing')
            // The panel's button is disabled, so it never mounts the action.
            ->assertDontSeeHtml("mountAction('startExecution')")
            ->assertDontSee('Start execution');
    }

    public function test_the_project_page_button_runs_the_stage_move_when_ready(): void
    {
        $project = $this->contracted(price: 1000, received: 1000);
        $this->settle($project, EngineeringStage::FeasibilityDecision);
        $this->settle($project, EngineeringStage::PermitsAndApprovals);

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->assertSeeHtml("mountAction('startExecution')")
            ->callAction('startExecution');

        $this->assertSame('drilling', $project->refresh()->status->getValue());
    }

    public function test_the_dashboard_counts_only_open_wells_as_funded_and_ready(): void
    {
        $this->contracted(price: 1000, received: 1000);
        $closed = $this->contracted(price: 1000, received: 1000);
        $closed->forceFill(['status' => 'closed'])->save();

        Livewire::withoutLazyLoading()->test(ProjectOverview::class)
            ->assertSeeInOrder(['Funded 70% or more', '1', 'Open wells past the funding threshold']);
    }

    public function test_a_finished_well_shows_no_funding_status_in_the_list(): void
    {
        $project = $this->contracted(price: 1000, received: 1000);
        $project->forceFill(['status' => 'closed'])->save();

        Livewire::test(ListProjects::class)
            ->assertTableColumnFormattedStateSet('payment_status', '—', $project);
    }

    public function test_the_engineering_tab_adds_deliverables_and_approves(): void
    {
        $project = $this->projectInPakistan();
        $feasibility = $this->stage($project, EngineeringStage::FeasibilityDecision);
        $record = StageDeliverableDefinition::where('stage', EngineeringStage::FeasibilityDecision->value)->firstOrFail();

        $tab = Livewire::test(EngineeringStagesRelationManager::class, [
            'ownerRecord' => $project,
            'pageClass' => ViewProject::class,
        ]);

        $tab->assertSuccessful()
            ->assertTableColumnExists('deliverables')
            ->callTableAction('addDeliverable', $feasibility, data: [
                'definition_id' => $record->id,
                'source' => ProjectDocument::SOURCE_LINK,
                'links' => "https://drive.example.com/decision\nhttps://drive.example.com/decision-annex",
            ])
            ->assertHasNoTableActionErrors()
            ->assertNotified('2 items added');

        $tab->callTableAction('approve', $feasibility, data: ['note' => 'Feasible'])
            ->assertNotified('Stage approved');

        $this->assertSame(ProjectEngineeringStage::APPROVED, $feasibility->refresh()->status);
    }

    public function test_the_engineering_tab_explains_a_refused_approval(): void
    {
        $project = $this->projectInPakistan();
        $drilling = $this->stage($project, EngineeringStage::DrillingAndCompletion);

        Livewire::test(EngineeringStagesRelationManager::class, [
            'ownerRecord' => $project,
            'pageClass' => ViewProject::class,
        ])
            ->callTableAction('approve', $drilling)
            ->assertNotified('Not possible yet');

        $this->assertNotSame(ProjectEngineeringStage::APPROVED, $drilling->refresh()->status);
    }

    // ---- Review follow-ups -------------------------------------------

    public function test_a_viewer_sees_no_stage_or_engineering_buttons(): void
    {
        $project = $this->projectInPakistan();
        $this->actingAs(User::factory()->create(['role' => UserRole::Viewer]));

        Livewire::test(ListProjects::class)
            ->assertTableActionHidden('signContract', $project)
            ->assertTableActionHidden('recordFunding', $project)
            ->assertTableActionHidden('cancel', $project);

        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->assertTableActionHidden('addDeliverable', $this->stage($project, EngineeringStage::DrillingAndCompletion))
            ->assertTableActionHidden('approve', $this->stage($project, EngineeringStage::DrillingAndCompletion))
            ->assertTableActionHidden('notApplicable', $this->stage($project, EngineeringStage::DrillingAndCompletion));
    }

    public function test_finance_records_funds_but_cannot_move_stages(): void
    {
        $project = $this->contracted();
        $this->actingAs(User::factory()->create(['role' => UserRole::Finance]));

        Livewire::test(ListProjects::class)
            ->assertTableActionVisible('recordFunding', $project)
            ->assertTableActionHidden('startExecution', $project);
    }

    public function test_a_top_up_adds_to_the_gift_instead_of_replacing_it(): void
    {
        $project = $this->contracted(price: 1000, received: 600);
        $this->assertSame(PaymentStatus::PartiallyFunded, $project->payment_status);

        app(RecordProjectFunding::class)->handle($project, 100);

        $project->refresh();
        $this->assertEquals(700, $project->amount_received);
        $this->assertSame(PaymentStatus::ReadyForExecution, $project->payment_status);
    }

    public function test_an_imported_well_already_drilling_can_move_to_construction(): void
    {
        $project = $this->projectInPakistan();
        $project->forceFill(['status' => 'drilling', 'entry_source' => 'imported'])->save();

        app(AdvanceProjectStage::class)->handle($project->refresh(), Construction::class);

        $this->assertSame('construction', $project->refresh()->status->getValue());
    }

    public function test_links_must_be_real_links_and_count_once(): void
    {
        $drilling = $this->stage($this->projectInPakistan(), EngineeringStage::DrillingAndCompletion);
        $photos = StageDeliverableDefinition::where('name', 'Drilling photographs')->firstOrFail();

        try {
            app(SubmitStageDeliverable::class)->handle($drilling, $photos, links: ['photo one']);
            $this->fail('Expected a non-link to be refused.');
        } catch (InvalidProjectTransition $e) {
            $this->assertStringContainsString('photo one', $e->getMessage());
        }

        app(SubmitStageDeliverable::class)->handle($drilling, $photos, links: ['https://a.test/1', 'https://a.test/1']);
        $this->assertSame(1, $drilling->submissions()->count());

        $this->expectException(InvalidProjectTransition::class);
        app(SubmitStageDeliverable::class)->handle($drilling, $photos, links: ['https://a.test/1']);
    }

    public function test_an_optional_stage_shows_no_progress_badge(): void
    {
        // Feasibility is optional for a solar (shallow) well.
        $feasibility = $this->stage($this->projectInPakistan(), EngineeringStage::FeasibilityDecision);

        $this->assertTrue($feasibility->isOptional());
        $this->assertNull($feasibility->deliverableProgress());
    }

    public function test_the_contract_button_works_from_the_projects_list(): void
    {
        $project = $this->projectInPakistan();

        Livewire::test(ListProjects::class)
            ->callTableAction('signContract', $project, data: [
                'implementer_id' => $this->partner()->id,
                'override_price' => 1000,
            ])
            ->assertHasNoTableActionErrors()
            ->assertNotified('Contract signed');

        $this->assertSame('contracted', $project->refresh()->status->getValue());
    }
}

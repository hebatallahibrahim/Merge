<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Domain\Donation\Models\Donation;
use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Implementer\Models\ImplementerPrice;
use App\Domain\Payment\Actions\ApproveProjectBudget;
use App\Domain\Payment\Actions\ApproveReconciliation;
use App\Domain\Payment\Actions\ReturnReconciliation;
use App\Domain\Payment\Actions\StartReconciliation;
use App\Domain\Payment\Actions\SubmitReconciliation;
use App\Domain\Payment\Models\ProjectPayment;
use App\Domain\Payment\Support\ProjectFinances;
use App\Domain\Payment\Support\ReconciliationStatus;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Enums\PartnerPermission;
use App\Enums\UserRole;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\RelationManagers\PaymentsRelationManager;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Funding controls and the final reconciliation (the client's workbook
 * of 19 November 2026): approved budget, admin fee, restriction, funding
 * gap, commitments, expenses, surplus or shortfall, and a reconciliation
 * Finance signs before the record is archived.
 */
class ProjectFinanceTest extends TestCase
{
    use RefreshDatabase;

    private User $finance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class, StageDeliverableSeeder::class]);

        $this->finance = User::factory()->create(['role' => UserRole::Finance]);
        $this->actingAs($this->finance);
    }

    private function project(array $attributes = []): Project
    {
        $project = Project::create([
            'project_id' => 'P-IH-WSH-2026-0'.random_int(1000, 9999),
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'country_id' => Country::where('iso_code', 'PK')->value('id'),
            'status' => 'construction',
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
            'contracted_amount' => 8000,
            'amount_received' => 6000,
            ...$attributes,
        ]);

        app(InitialiseEngineeringStages::class)->handle($project);

        return $project->refresh();
    }

    private function pay(Project $project, string $direction, float $amount, ?string $category = null): void
    {
        $project->payments()->create([
            'direction' => $direction, 'amount' => $amount, 'expense_category' => $category,
            'occurred_at' => today(), 'currency' => 'USD',
        ]);
    }

    public function test_the_figures_follow_budget_payments_and_expenses(): void
    {
        $project = $this->project();
        app(ApproveProjectBudget::class)->handle($project, $this->finance, 9000, 500, 'Solar well in Sindh only');

        $this->pay($project, ProjectPayment::DIRECTION_OUT, 5600);
        $this->pay($project, ProjectPayment::DIRECTION_EXPENSE, 400, 'testing');

        $f = ProjectFinances::of($project->refresh());

        $this->assertSame(9000.0, $f['budget']);
        $this->assertSame(500.0, $f['admin_fee']);
        $this->assertSame(6000.0, $f['received']);
        $this->assertSame(3000.0, $f['gap']);
        $this->assertSame(8000.0, $f['committed']);
        $this->assertSame(5600.0, $f['paid']);
        $this->assertSame(400.0, $f['expenses']);
        $this->assertSame(6000.0, $f['spent']);
        $this->assertSame(2400.0, $f['to_pay']);
        $this->assertSame(-3000.0, $f['variance']);
        $this->assertSame(0.0, $f['balance']);
        $this->assertSame('Solar well in Sindh only', $project->donor_restriction);
        $this->assertSame($this->finance->id, $project->budget_approved_by);
    }

    public function test_only_finance_approves_a_budget(): void
    {
        $this->expectException(InvalidProjectTransition::class);
        app(ApproveProjectBudget::class)->handle($this->project(), User::factory()->create(['role' => UserRole::Operations]), 9000);
    }

    public function test_a_reconciliation_that_does_not_balance_needs_notes_before_it_is_submitted(): void
    {
        $project = $this->project();
        $this->pay($project, ProjectPayment::DIRECTION_OUT, 5000);
        app(StartReconciliation::class)->handle($project, $this->finance);

        try {
            app(SubmitReconciliation::class)->handle($project, $this->finance);
            $this->fail('A reconciliation with money left over went through unexplained.');
        } catch (InvalidProjectTransition $e) {
            $this->assertStringContainsString('say why', $e->getMessage());
        }

        $reconciliation = app(SubmitReconciliation::class)->handle($project, $this->finance, '1,000 held back for the final 30% instalment.');

        $this->assertEquals(1000, $reconciliation->figures['balance']);
        $this->assertSame($this->finance->id, $reconciliation->reconciled_by);
        $this->assertSame(ReconciliationStatus::PendingApproval, $project->reconciliationStatus());
        $this->assertSame(1, $project->reconciliations()->count());
    }

    public function test_the_reconciliation_moves_through_its_stages_to_a_second_persons_approval(): void
    {
        $project = $this->project(['amount_received' => 8000]);
        app(ApproveProjectBudget::class)->handle($project, $this->finance, 8000);
        $this->pay($project, ProjectPayment::DIRECTION_OUT, 8000);
        $approver = User::factory()->create(['role' => UserRole::Finance]);

        $this->assertSame(ReconciliationStatus::Pending, $project->reconciliationStatus());

        app(StartReconciliation::class)->handle($project->refresh(), $this->finance);
        $this->assertSame(ReconciliationStatus::InProgress, $project->reconciliationStatus());

        try {
            app(StartReconciliation::class)->handle($project, $this->finance);
            $this->fail('A second reconciliation was started beside an open one.');
        } catch (InvalidProjectTransition) {
        }

        app(SubmitReconciliation::class)->handle($project, $this->finance);
        $this->assertSame(ReconciliationStatus::PendingApproval, $project->reconciliationStatus());
        $this->assertFalse($project->isReconciled());

        // Whoever prepared it does not approve it.
        try {
            app(ApproveReconciliation::class)->handle($project, $this->finance);
            $this->fail('The preparer approved their own reconciliation.');
        } catch (InvalidProjectTransition $e) {
            $this->assertStringContainsString('someone other', $e->getMessage());
        }

        // Sent back, then submitted again.
        app(ReturnReconciliation::class)->handle($project, $approver, 'Attach the final invoice.');
        $this->assertSame(ReconciliationStatus::InProgress, $project->reconciliationStatus());
        $this->assertStringContainsString('Returned by '.$approver->name, (string) $project->reconciliations()->value('explanation'));

        app(SubmitReconciliation::class)->handle($project, $this->finance, 'Invoice attached.');
        $reconciliation = app(ApproveReconciliation::class)->handle($project, $approver);

        $this->assertSame(ReconciliationStatus::Reconciled, $project->reconciliationStatus());
        $this->assertSame($approver->id, $reconciliation->approved_by);
        $this->assertNotNull($reconciliation->approved_at);
        $this->assertTrue($project->isReconciled());
        $this->assertSame('Reconciled and Closed', $project->reconciliationStatus()->label());
    }

    public function test_the_tab_offers_each_reconciliation_step_to_the_right_person(): void
    {
        $project = $this->project(['amount_received' => 8000]);
        app(ApproveProjectBudget::class)->handle($project, $this->finance, 8000);
        $this->pay($project, ProjectPayment::DIRECTION_OUT, 8000);
        $tab = fn () => Livewire::test(PaymentsRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class]);

        $tab()->assertSee('Pending Reconciliation')
            ->assertActionHidden(TestAction::make('submitReconciliation')->table())
            ->callAction(TestAction::make('startReconciliation')->table(), data: ['notes' => 'Checking invoices.'])
            ->assertHasNoActionErrors();

        $tab()->assertSee('Reconciliation In Progress')
            ->assertActionHidden(TestAction::make('startReconciliation')->table())
            ->callAction(TestAction::make('submitReconciliation')->table(), data: ['notes' => 'All paid.'])
            ->assertHasNoActionErrors();

        // The preparer cannot approve; a colleague can.
        $tab()->assertSee('Pending Approval')->assertActionHidden(TestAction::make('approveReconciliation')->table());

        $this->actingAs(User::factory()->create(['role' => UserRole::Finance]));
        $tab()->callAction(TestAction::make('approveReconciliation')->table())->assertHasNoActionErrors();

        $this->assertTrue($project->isReconciled());
        $tab()->assertSee('Reconciled and Closed')->assertSee('Reconcile Again');
    }

    public function test_spending_far_beyond_the_budget_needs_an_explanation(): void
    {
        $project = $this->project(['amount_received' => 10000]);
        app(ApproveProjectBudget::class)->handle($project, $this->finance, 9000);
        $this->pay($project, ProjectPayment::DIRECTION_OUT, 10000);

        $f = ProjectFinances::of($project->refresh());
        $this->assertSame(0.0, $f['balance']);
        $this->assertTrue(ProjectFinances::needsExplanation($f));
    }

    public function test_funds_received_on_the_tab_update_the_funding_status(): void
    {
        $project = $this->project(['amount_received' => 0]);

        Livewire::test(PaymentsRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->callAction(TestAction::make('recordFunds')->table(), data: ['amount' => 6000])
            ->assertHasNoActionErrors();

        $project->refresh();
        $this->assertSame('6000.00', (string) $project->amount_received);
        $this->assertSame('ready_for_execution', $project->payment_status->value);

        // Reaching the contract price turns it Fully Funded on its own.
        Livewire::test(PaymentsRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->callAction(TestAction::make('recordFunds')->table(), data: ['amount' => 2000])
            ->assertHasNoActionErrors();

        $this->assertSame('Fully Funded', $project->refresh()->payment_status->label());
    }

    public function test_a_correction_and_a_refund_are_kept_apart_with_the_trail(): void
    {
        $project = $this->project(['amount_received' => 8000]);
        $tab = fn () => Livewire::test(PaymentsRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class]);

        $tab()->callAction(TestAction::make('adjustFunds')->table(), data: [
            'adjustment_type' => ProjectPayment::ADJUSTMENT_CORRECTION, 'amount' => -500, 'reason' => 'Typed 8,000 instead of 7,500.',
        ])->assertHasNoActionErrors();

        // A refund is always money off, whichever sign was typed.
        $tab()->callAction(TestAction::make('adjustFunds')->table(), data: [
            'adjustment_type' => ProjectPayment::ADJUSTMENT_REFUND, 'amount' => 1000, 'reason' => 'Donor asked for part of the gift back.',
        ])->assertHasNoActionErrors();

        $tab()->callAction(TestAction::make('adjustFunds')->table(), data: ['amount' => 100, 'reason' => 'No type'])
            ->assertHasActionErrors(['adjustment_type']);

        $project->refresh();
        $this->assertSame('6500.00', (string) $project->amount_received);

        $correction = $project->payments()->where('adjustment_type', ProjectPayment::ADJUSTMENT_CORRECTION)->sole();
        $refund = $project->payments()->where('adjustment_type', ProjectPayment::ADJUSTMENT_REFUND)->sole();
        $this->assertSame('-500.00', (string) $correction->amount);
        $this->assertSame('-1000.00', (string) $refund->amount);
        $this->assertSame($this->finance->id, (int) $refund->recorded_by);
        $this->assertSame('Refund to Donor', $refund->kindLabel());
        $this->assertSame('Correction', $correction->kindLabel());
        $this->assertSame(1000.0, ProjectFinances::of($project)['refunded']);

        $tab()->assertSee('Refunded to Donor')->assertSee($this->finance->name);
    }

    public function test_a_partner_payment_can_be_the_full_amount_or_a_custom_amount_up_to_what_is_unpaid(): void
    {
        $project = $this->project(['contracted_amount' => 4000]);
        $tab = fn () => Livewire::test(PaymentsRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class]);
        $pay = fn (mixed $installment, float $amount): array => [
            'installment' => $installment, 'amount' => $amount, 'occurred_at' => today()->toDateString(),
        ];

        $tab()->callAction(TestAction::make('recordPartnerPayment')->table(), data: $pay(ProjectPayment::INSTALLMENT_CUSTOM, 1500))
            ->assertHasNoActionErrors();

        // 2,500 is left: a custom amount beyond it is refused, and so is the full 100%.
        $tab()->callAction(TestAction::make('recordPartnerPayment')->table(), data: $pay(ProjectPayment::INSTALLMENT_CUSTOM, 3000))
            ->assertHasActionErrors(['amount']);
        $tab()->callAction(TestAction::make('recordPartnerPayment')->table(), data: $pay(100, 4000))
            ->assertHasActionErrors(['amount']);

        $tab()->callAction(TestAction::make('recordPartnerPayment')->table(), data: $pay(ProjectPayment::INSTALLMENT_CUSTOM, 2500))
            ->assertHasNoActionErrors();

        $rows = $project->payments()->where('direction', ProjectPayment::DIRECTION_OUT)->get();
        $this->assertCount(2, $rows);
        $this->assertTrue($rows->every(fn (ProjectPayment $p): bool => $p->installment_percentage === null));

        // The full amount, on a well with nothing paid yet.
        $other = $this->project(['contracted_amount' => 4000]);
        Livewire::test(PaymentsRelationManager::class, ['ownerRecord' => $other, 'pageClass' => ViewProject::class])
            ->callAction(TestAction::make('recordPartnerPayment')->table(), data: $pay(100, 4000))
            ->assertHasNoActionErrors();
        $this->assertSame(100, $other->payments()->sole()->installment_percentage);
    }

    public function test_the_budget_takes_a_fee_rate_and_an_approval_date_and_stays_apart_from_the_net_donation(): void
    {
        $donation = Donation::create([
            'reference' => 'GIFT-TEST-1', 'amount' => 10000, 'quantity' => 1, 'currency' => 'USD', 'received_at' => now(),
        ]);
        $project = $this->project(['donation_id' => $donation->id]);

        Livewire::test(PaymentsRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->callAction(TestAction::make('budget')->table(), data: [
                'admin_fee_basis' => 'rate', 'admin_fee_rate' => 10,
                'approved_budget' => 8500, 'budget_approved_on' => '2026-11-30',
            ])
            ->assertHasNoActionErrors();

        $project->refresh();
        $this->assertSame('1000.00', (string) $project->admin_fee);
        $this->assertSame('10.00', (string) $project->admin_fee_rate);
        // Net donation is 9,000; the budget is its own figure.
        $this->assertSame('8500.00', (string) $project->approved_budget);
        $this->assertSame(9000.0, ProjectFinances::of($project)['net_donation']);
        $this->assertSame('2026-11-30', $project->budget_approved_at->toDateString());
        $this->assertSame($this->finance->id, (int) $project->budget_approved_by);

        try {
            app(ApproveProjectBudget::class)->handle($project, $this->finance, 8500, approvedOn: today()->addDay());
            $this->fail('A budget was approved with a date in the future.');
        } catch (InvalidProjectTransition) {
        }
    }

    public function test_an_expense_is_recorded_and_can_be_corrected(): void
    {
        $project = $this->project();

        Livewire::test(PaymentsRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->callAction(TestAction::make('recordExpense')->table(), data: [
                'expense_category' => 'transport',
                'amount' => 250,
                'occurred_at' => today()->toDateString(),
            ])
            ->assertHasNoActionErrors();

        $expense = ProjectPayment::where('direction', ProjectPayment::DIRECTION_EXPENSE)->firstOrFail();
        $this->assertSame('transport', $expense->expense_category);

        Livewire::test(PaymentsRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->callTableAction('delete', $expense);

        $this->assertSame(0, ProjectPayment::where('direction', ProjectPayment::DIRECTION_EXPENSE)->count());
    }

    public function test_a_partner_sees_only_what_it_was_paid(): void
    {
        // The partner building the well, allowed its Payments tab. Filament
        // 5.12 enforces the tab's access rule, so an unrelated partner
        // login no longer opens it at all.
        $implementer = Implementer::where('name', 'Help In Need')->firstOrFail();
        $project = $this->project(['implementer_id' => $implementer->id]);
        $this->pay($project, ProjectPayment::DIRECTION_OUT, 1000);
        $this->pay($project, ProjectPayment::DIRECTION_EXPENSE, 300, 'permits');

        $partner = User::factory()->create([
            'role' => UserRole::Partner, 'implementer_id' => $implementer->id,
            'partner_permissions' => [PartnerPermission::ViewPayments->value],
        ]);
        $this->actingAs($partner);

        Livewire::test(PaymentsRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->assertCanSeeTableRecords(ProjectPayment::where('direction', ProjectPayment::DIRECTION_OUT)->get())
            ->assertCanNotSeeTableRecords(ProjectPayment::where('direction', ProjectPayment::DIRECTION_EXPENSE)->get())
            ->assertActionHidden(TestAction::make('budget')->table());
    }

    public function test_a_changed_rate_keeps_its_old_value(): void
    {
        $price = ImplementerPrice::firstOrFail();
        $old = (string) $price->price;

        $price->update(['price' => (float) $price->price + 250]);

        $log = DB::table('price_change_log')->where('implementer_price_id', $price->id)->first();
        $this->assertNotNull($log);
        $this->assertSame($old, (string) $log->previous_price);
        $this->assertSame($this->finance->id, (int) $log->changed_by);
        $this->assertCount(1, $price->history());
    }

    public function test_an_instalment_cannot_be_more_than_its_share_of_the_contract(): void
    {
        // QA recorded $10,000 as the 70% of a $4,500 contract.
        $project = $this->project(['contracted_amount' => 4500]);
        $tab = fn () => Livewire::test(PaymentsRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class]);
        $out = fn (float $amount): array => [
            'installment' => 70,
            'amount' => $amount, 'occurred_at' => today()->toDateString(),
        ];

        $tab()->callAction(TestAction::make('recordPartnerPayment')->table(), data: $out(10000))
            ->assertHasActionErrors(['amount']);

        $tab()->callAction(TestAction::make('recordPartnerPayment')->table(), data: $out(3150))
            ->assertHasNoActionErrors();

        $this->assertSame(1, $project->payments()->where('direction', ProjectPayment::DIRECTION_OUT)->count());
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Implementer\Models\ImplementerPrice;
use App\Domain\Payment\Actions\ApproveProjectBudget;
use App\Domain\Payment\Actions\ReconcileProjectFinances;
use App\Domain\Payment\Models\ProjectPayment;
use App\Domain\Payment\Support\ProjectFinances;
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

    public function test_a_reconciliation_that_does_not_balance_needs_an_explanation(): void
    {
        $project = $this->project();
        $this->pay($project, ProjectPayment::DIRECTION_OUT, 5000);

        try {
            app(ReconcileProjectFinances::class)->handle($project, $this->finance);
            $this->fail('A reconciliation with a surplus went through unexplained.');
        } catch (InvalidProjectTransition $e) {
            $this->assertStringContainsString('say why', $e->getMessage());
        }

        $reconciliation = app(ReconcileProjectFinances::class)->handle($project, $this->finance, '1,000 held back for the final 30% instalment.');

        $this->assertEquals(1000, $reconciliation->figures['balance']);
        $this->assertSame($this->finance->id, $reconciliation->reconciled_by);
        $this->assertSame(1, $project->reconciliations()->count());
    }

    public function test_a_balanced_reconciliation_needs_no_explanation(): void
    {
        $project = $this->project(['amount_received' => 8000]);
        app(ApproveProjectBudget::class)->handle($project, $this->finance, 8000);
        $this->pay($project, ProjectPayment::DIRECTION_OUT, 8000);

        app(ReconcileProjectFinances::class)->handle($project->refresh(), $this->finance);

        $this->assertSame(1, $project->reconciliations()->count());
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
            ->callAction(TestAction::make('record')->table(), data: [
                'direction' => ProjectPayment::DIRECTION_IN,
                'amount' => 6000,
                'occurred_at' => today()->toDateString(),
            ])
            ->assertHasNoActionErrors();

        $project->refresh();
        $this->assertSame('6000.00', (string) $project->amount_received);
        $this->assertSame('ready_for_execution', $project->payment_status->value);
    }

    public function test_an_expense_is_recorded_and_can_be_corrected(): void
    {
        $project = $this->project();

        Livewire::test(PaymentsRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->callAction(TestAction::make('record')->table(), data: [
                'direction' => ProjectPayment::DIRECTION_EXPENSE,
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
            'direction' => ProjectPayment::DIRECTION_OUT, 'installment_percentage' => 70,
            'amount' => $amount, 'occurred_at' => today()->toDateString(),
        ];

        $tab()->callAction(TestAction::make('record')->table(), data: $out(10000))
            ->assertHasActionErrors(['amount']);

        $tab()->callAction(TestAction::make('record')->table(), data: $out(3150))
            ->assertHasNoActionErrors();

        $this->assertSame(1, $project->payments()->where('direction', ProjectPayment::DIRECTION_OUT)->count());
    }
}

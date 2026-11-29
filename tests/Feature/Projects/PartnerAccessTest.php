<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Domain\Contract\Actions\AcceptAgreement;
use App\Domain\Contract\Actions\SignContract;
use App\Domain\Contract\Actions\UpdateAgreementTerms;
use App\Domain\Contract\Exceptions\AgreementRefused;
use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Engineering\Models\WellTypeStage;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Payment\Models\ProjectPayment;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Enums\PartnerPermission;
use App\Enums\UserRole;
use App\Filament\Resources\Implementers\Pages\EditImplementer;
use App\Filament\Resources\Implementers\RelationManagers\LoginsRelationManager;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\Projects\RelationManagers\EngineeringStagesRelationManager;
use App\Filament\Resources\Projects\RelationManagers\PaymentsRelationManager;
use App\Filament\Resources\Projects\RelationManagers\TechnicalChangesRelationManager;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The client's request of 6 November 2026: a partner has its own login,
 * sees and works only its own wells, and accepts each well's agreement
 * online. The agreement can be printed.
 */
class PartnerAccessTest extends TestCase
{
    use RefreshDatabase;

    private static int $sequence = 0;

    private Implementer $hin;

    private Implementer $other;

    private User $partner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class, StageDeliverableSeeder::class]);

        $this->hin = Implementer::where('name', 'Help In Need')->firstOrFail();
        $this->other = Implementer::where('name', 'ALDIAA SOCIETY')->firstOrFail();
        $this->partner = User::factory()->create(['role' => UserRole::Partner, 'implementer_id' => $this->hin->id]);
    }

    private function project(Implementer $implementer, array $attributes = []): Project
    {
        $project = Project::create([
            'project_id' => 'P-IH-WSH-2026-'.str_pad((string) (60000 + ++self::$sequence), 5, '0', STR_PAD_LEFT),
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'country_id' => Country::where('iso_code', 'PK')->value('id'),
            'implementer_id' => $implementer->id,
            'status' => 'contracted',
            'payment_status' => 'not_funded',
            'amount_received' => 1000,
            'historical_donor_name' => 'Ahmed Hassan',
            'entry_source' => 'gift',
            ...$attributes,
        ]);

        app(InitialiseEngineeringStages::class)->handle($project);

        return $project->refresh();
    }

    /** A Pakistan well contracted with Help In Need, as the team does it. */
    private function contracted(array $terms = []): Project
    {
        $project = $this->project($this->hin, ['status' => 'country_assigned', 'implementer_id' => null]);

        $this->actingAs(User::factory()->create(['role' => UserRole::Operations]));
        app(SignContract::class)->handle(...['project' => $project, 'implementer' => $this->hin, 'overridePrice' => 1000.0, ...$terms]);

        return $project->refresh();
    }

    public function test_a_partner_sees_only_its_own_wells(): void
    {
        $own = $this->project($this->hin);
        $theirs = $this->project($this->other);

        $this->actingAs($this->partner);

        Livewire::test(ListProjects::class)
            ->assertCanSeeTableRecords([$own])
            ->assertCanNotSeeTableRecords([$theirs]);

        $this->get("/wells/projects/{$own->id}")->assertOk()->assertDontSee('Ahmed Hassan');
        $this->get("/wells/projects/{$theirs->id}")->assertNotFound();
        $this->get("/wells/projects/{$own->id}/edit")->assertForbidden();
    }

    public function test_a_partner_sees_nothing_of_the_charitys_set_up(): void
    {
        $this->actingAs($this->partner);

        $this->get('/wells')->assertOk()->assertDontSee('Engineering approvals outstanding');

        foreach (['/wells/donations', '/wells/partners', '/wells/sponsorship-items', '/wells/waiting-list/waiting-list-entries'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_a_partner_login_with_no_partner_is_kept_out(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Partner]));

        $this->get('/wells')->assertForbidden();
    }

    public function test_a_partner_hands_in_evidence_and_sends_for_review_but_cannot_approve(): void
    {
        $project = $this->project($this->hin);
        $stage = $project->engineeringStages()->where('stage', EngineeringStage::ProjectDesign->value)->first();
        $stage->forceFill(['status' => ProjectEngineeringStage::IN_PROGRESS, 'requirement' => WellTypeStage::OPTIONAL])->save();

        $this->actingAs($this->partner);

        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->assertTableActionVisible('addDeliverable', $stage)
            ->assertTableActionHidden('approve', $stage)
            ->assertTableActionHidden('reject', $stage)
            ->assertTableActionHidden('requirements', $stage)
            ->callTableAction('sendForReview', $stage)
            ->assertHasNoTableActionErrors();

        $this->assertSame(ProjectEngineeringStage::SUBMITTED, $stage->refresh()->status);
    }

    public function test_a_stage_with_evidence_missing_is_not_sent(): void
    {
        $project = $this->project($this->hin);
        $stage = $project->engineeringStages()->where('stage', EngineeringStage::ProjectDesign->value)->first();
        $stage->forceFill(['status' => ProjectEngineeringStage::IN_PROGRESS, 'requirement' => WellTypeStage::REQUIRED])->save();

        $this->actingAs($this->partner);

        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->callTableAction('sendForReview', $stage);

        $this->assertSame(ProjectEngineeringStage::IN_PROGRESS, $stage->refresh()->status);
    }

    public function test_a_partner_sees_the_payments_made_to_it_not_the_gifts(): void
    {
        $project = $this->project($this->hin);
        $in = ProjectPayment::create(['project_id' => $project->id, 'direction' => ProjectPayment::DIRECTION_IN, 'amount' => 1000, 'currency' => 'USD', 'occurred_at' => now()]);
        $out = ProjectPayment::create(['project_id' => $project->id, 'direction' => ProjectPayment::DIRECTION_OUT, 'amount' => 700, 'currency' => 'USD', 'occurred_at' => now()]);

        $this->actingAs($this->partner);

        Livewire::test(PaymentsRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->assertCanSeeTableRecords([$out])
            ->assertCanNotSeeTableRecords([$in]);
    }

    public function test_the_agreement_carries_its_term_and_is_accepted_by_the_partner(): void
    {
        $project = $this->contracted(['specifications' => 'Solar pump, 5,000 L tank.', 'startsOn' => '2026-12-01', 'endsOn' => '2027-01-29']);
        $contract = $project->contract;

        $this->assertSame(60, $contract->durationDays());
        $this->assertSame([], $contract->missingTerms());

        app(AcceptAgreement::class)->handle($contract, $this->partner, 'Imran Khan', '10.0.0.1');

        $contract->refresh();
        $this->assertTrue($contract->isAccepted());
        $this->assertSame('Imran Khan', $contract->accepted_name);
        $this->assertSame($this->partner->id, $contract->accepted_by);
    }

    public function test_only_the_partner_named_accepts_and_only_complete_terms(): void
    {
        $project = $this->contracted();
        $stranger = User::factory()->create(['role' => UserRole::Partner, 'implementer_id' => $this->other->id]);

        try {
            app(AcceptAgreement::class)->handle($project->contract, $stranger, 'Someone');
            $this->fail('Another partner accepted the agreement.');
        } catch (AgreementRefused) {
        }

        $this->expectException(AgreementRefused::class);
        app(AcceptAgreement::class)->handle($project->contract, $this->partner, 'Imran Khan');
    }

    public function test_changing_accepted_terms_withdraws_the_acceptance(): void
    {
        $project = $this->contracted(['specifications' => 'Hand pump.', 'startsOn' => '2026-12-01', 'endsOn' => '2026-12-31']);
        app(AcceptAgreement::class)->handle($project->contract, $this->partner, 'Imran Khan');

        app(UpdateAgreementTerms::class)->handle($project->contract->refresh(), ['ends_on' => '2027-01-15', 'contracted_price' => 1200]);

        $contract = $project->contract->refresh();
        $this->assertFalse($contract->isAccepted());
        $this->assertSame('2027-01-15', $contract->expected_delivery->toDateString());
        $this->assertEquals(1200, $project->refresh()->contracted_amount);

        // Saving the same terms again is not a change.
        app(AcceptAgreement::class)->handle($contract, $this->partner, 'Imran Khan');
        app(UpdateAgreementTerms::class)->handle($contract->refresh(), ['ends_on' => '2027-01-15']);
        $this->assertTrue($contract->refresh()->isAccepted());
    }

    public function test_the_partner_accepts_from_the_project_page(): void
    {
        $project = $this->contracted(['specifications' => 'Hand pump.', 'startsOn' => '2026-12-01', 'endsOn' => '2026-12-31']);

        $this->actingAs($this->partner);

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->assertActionHidden('editAgreement')
            ->callAction('acceptAgreement', data: ['read' => true, 'name' => 'Imran Khan'])
            ->assertHasNoActionErrors();

        $this->assertTrue($project->contract->refresh()->isAccepted());
    }

    public function test_the_agreement_prints_for_its_partner_and_the_team_only(): void
    {
        $project = $this->contracted(['specifications' => 'Solar pump, 5,000 L tank.', 'startsOn' => '2026-12-01', 'endsOn' => '2026-12-31']);
        $url = route('agreements.print', $project->contract);

        $this->actingAs($this->partner)->get($url)
            ->assertOk()
            ->assertSee($project->contract->reference)
            ->assertSee('Solar pump, 5,000 L tank.')
            ->assertSee('31 days')
            ->assertSee('Not yet accepted');

        $this->actingAs(User::factory()->create(['role' => UserRole::Viewer]))->get($url)->assertOk();

        $stranger = User::factory()->create(['role' => UserRole::Partner, 'implementer_id' => $this->other->id]);
        $this->actingAs($stranger)->get($url)->assertForbidden();

        auth()->logout();
        $this->get($url)->assertRedirect('/wells/login');
    }

    public function test_a_login_does_only_what_is_ticked_on_it(): void
    {
        $project = $this->contracted(['specifications' => 'Hand pump.', 'startsOn' => '2026-12-01', 'endsOn' => '2026-12-31']);
        $stage = $project->engineeringStages()->where('stage', EngineeringStage::ProjectDesign->value)->first();
        $stage->forceFill(['status' => ProjectEngineeringStage::IN_PROGRESS])->save();

        // Hands in evidence, and nothing else.
        $this->partner->update(['partner_permissions' => [PartnerPermission::HandInEvidence->value]]);
        $this->actingAs($this->partner->refresh());

        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->assertTableActionVisible('addDeliverable', $stage)
            ->assertTableActionHidden('sendForReview', $stage);

        $this->assertFalse(PaymentsRelationManager::canViewForRecord($project, ViewProject::class));
        $this->assertFalse(DocumentsRelationManager::canViewForRecord($project, ViewProject::class));
        $this->assertFalse(TechnicalChangesRelationManager::canViewForRecord($project, ViewProject::class));

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->assertActionHidden('acceptAgreement')
            ->assertActionHidden('printAgreement');

        $this->get(route('agreements.print', $project->contract))->assertForbidden();

        $this->expectException(AgreementRefused::class);
        app(AcceptAgreement::class)->handle($project->contract, $this->partner, 'Imran Khan');
    }

    public function test_the_team_sets_up_a_partner_login_with_its_boxes(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Operations]));

        Livewire::test(LoginsRelationManager::class, ['ownerRecord' => $this->hin, 'pageClass' => EditImplementer::class])
            ->callTableAction('create', data: [
                'name' => 'Imran Khan',
                'email' => 'imran@hin.test',
                'password' => 'a-long-password',
                'partner_permissions' => [PartnerPermission::HandInEvidence->value, PartnerPermission::ViewAgreement->value],
            ])
            ->assertHasNoTableActionErrors();

        $login = User::where('email', 'imran@hin.test')->sole();
        $this->assertSame(UserRole::Partner, $login->role);
        $this->assertSame($this->hin->id, $login->implementer_id);
        $this->assertTrue($login->hasPartnerPermission(PartnerPermission::ViewAgreement));
        $this->assertFalse($login->hasPartnerPermission(PartnerPermission::ViewPayments));

        // Only those who run projects see the tab.
        $this->actingAs(User::factory()->create(['role' => UserRole::Finance]));
        $this->assertFalse(LoginsRelationManager::canViewForRecord($this->hin, EditImplementer::class));
    }
}

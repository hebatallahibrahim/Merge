<?php

declare(strict_types=1);

namespace Tests\Feature\QA;

use App\Domain\Contract\Actions\SignContract;
use App\Domain\Donation\Models\Donation;
use App\Domain\Donation\Support\TestGift;
use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Engineering\Actions\SubmitStageDeliverable;
use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Engineering\Models\StageDeliverableDefinition;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Integration\Models\VirtuousWebhookEvent;
use App\Domain\Payment\Models\ProjectPayment;
use App\Domain\Project\Actions\AdvanceProjectStage;
use App\Domain\Project\Actions\AssignCountry;
use App\Domain\Project\Actions\CancelProject;
use App\Domain\Project\Actions\CloseProject;
use App\Domain\Project\Actions\RecordProjectFunding;
use App\Domain\Project\Actions\StartExecution;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Domain\Project\States\Cancelled;
use App\Domain\Project\States\Closed;
use App\Domain\Project\States\Construction;
use App\Domain\Project\States\Contracted;
use App\Domain\Project\States\Inauguration;
use App\Domain\Project\Support\NextStep;
use App\Domain\Project\Support\ProjectIdGenerator;
use App\Domain\Sponsorship\Models\SponsorshipItem;
use App\Enums\UserRole;
use App\Filament\Resources\Donations\Pages\ListDonations;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Widgets\LatestNotifications;
use App\Jobs\ProcessVirtuousGift;
use App\Models\User;
use App\Notifications\TeamNotifier;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;
use Throwable;

/**
 * QA pass before the client demo: edge cases around roles, the next-step
 * panel, project codes, test gifts, gift processing, notifications and
 * the CRS code migration. Failing tests here document real defects and
 * are deliberately left failing.
 */
class EdgeCaseTest extends TestCase
{
    use RefreshDatabase;

    private static int $sequence = 0;

    private User $admin;

    private User $operations;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class, StageDeliverableSeeder::class]);

        $this->admin = User::factory()->create(['role' => UserRole::Administrator]);
        $this->operations = User::factory()->create(['role' => UserRole::Operations]);
    }

    // ---- helpers --------------------------------------------------------

    private function user(UserRole $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function pakistan(): Country
    {
        return Country::where('iso_code', 'PK')->firstOrFail();
    }

    private function partner(): Implementer
    {
        return Implementer::where('name', 'Help In Need')->firstOrFail();
    }

    private function project(string $status = 'donation_received', array $attributes = [], bool $stages = true): Project
    {
        $project = Project::create([
            'project_id' => 'P-IH-WSH-2026-'.str_pad((string) (50000 + ++self::$sequence), 5, '0', STR_PAD_LEFT),
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'country_id' => $status === 'donation_received' ? null : $this->pakistan()->id,
            'status' => $status,
            'payment_status' => 'not_funded',
            'amount_received' => 1000,
            'entry_source' => 'gift',
            ...$attributes,
        ]);

        if ($stages) {
            app(InitialiseEngineeringStages::class)->handle($project);
        }

        return $project->refresh();
    }

    private function contracted(float $price = 1000, float $received = 1000): Project
    {
        $project = $this->project('country_assigned', ['amount_received' => $received]);
        app(SignContract::class)->handle($project, $this->partner(), overridePrice: $price);

        return $project->refresh();
    }

    private function settle(Project $project, EngineeringStage ...$stages): void
    {
        foreach ($stages as $stage) {
            $project->engineeringStages()->where('stage', $stage->value)
                ->update(['status' => ProjectEngineeringStage::APPROVED]);
        }
    }

    private function readyToDrill(): Project
    {
        $project = $this->contracted();
        $this->settle($project, EngineeringStage::FeasibilityDecision, EngineeringStage::PermitsAndApprovals);

        return $project->refresh();
    }

    private function readyToClose(): Project
    {
        $project = $this->project('inauguration');
        $this->settle($project, EngineeringStage::TechnicalAcceptance, EngineeringStage::Handover);

        return $project->refresh();
    }

    private function solarItem(array $countries = ['PK', 'GH'], bool $createsProject = true, string $name = 'Solar Well (Pakistan or Ghana)'): SponsorshipItem
    {
        $item = SponsorshipItem::create([
            'external_name' => $name,
            'donor_price' => 1500,
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'creates_project' => $createsProject,
            'is_active' => true,
        ]);
        $item->countries()->attach(Country::whereIn('iso_code', $countries)->pluck('id'));

        return $item;
    }

    /** @param  array<string, mixed>  $payload */
    private function gift(array $payload): VirtuousWebhookEvent
    {
        $event = VirtuousWebhookEvent::create([
            'event_type' => 'Gift.Created',
            'payload' => $payload + [
                'contactName' => 'Ahmed Hassan',
                'amount' => 1500,
                'quantity' => 1,
                'designation' => ['name' => 'Solar Well (Pakistan or Ghana)'],
            ],
            'received_at' => now(),
        ]);

        ProcessVirtuousGift::dispatchSync($event);

        return $event->refresh();
    }

    private function demoGiftProject(): Project
    {
        $this->solarItem();
        $this->artisan('wms:demo-gift')->assertSuccessful();

        return Project::sole();
    }

    /**
     * Mounts and runs an action the way a hand-crafted Livewire request
     * would, without Filament's test helper first asserting it is visible.
     */
    private function forceAction(mixed $component, string $name, array $data = []): void
    {
        try {
            $component->call('mountAction', $name);
            foreach ($data as $key => $value) {
                $component->set("mountedActions.0.data.{$key}", $value);
            }
            $component->call('callMountedAction');
        } catch (Throwable) {
            // Being refused with an exception is fine; what matters is that nothing changed.
        }
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_10_26_000100_restore_crs_codes_on_imported_projects.php');
    }

    // =====================================================================
    // Roles on the project page
    // =====================================================================

    public function test_viewer_sees_no_stage_or_edit_actions_on_the_project_page(): void
    {
        $this->actingAs($this->user(UserRole::Viewer));

        Livewire::test(ViewProject::class, ['record' => $this->project()->getRouteKey()])
            ->assertOk()
            ->assertActionHidden('assignCountry')
            ->assertActionHidden('cancel')
            ->assertActionHidden('recordFunding')
            ->assertActionHidden('edit');

        Livewire::test(ViewProject::class, ['record' => $this->readyToDrill()->getRouteKey()])
            ->assertOk()
            ->assertActionHidden('startExecution')
            ->assertActionHidden('cancel');
    }

    public function test_viewer_cannot_run_any_stage_action_by_calling_it_directly(): void
    {
        $gift = $this->project();
        $placed = $this->project('country_assigned');
        $ready = $this->readyToDrill();
        $closing = $this->readyToClose();
        $historyBefore = DB::table('project_status_histories')->count();

        $this->actingAs($this->user(UserRole::Viewer));

        $page = fn (Project $p) => Livewire::test(ViewProject::class, ['record' => $p->getRouteKey()]);

        $this->forceAction($page($gift), 'assignCountry', ['method' => 'assigned_by_manager', 'country_id' => $this->pakistan()->id]);
        $this->forceAction($page($placed), 'signContract', ['implementer_id' => $this->partner()->id, 'override_price' => 1000]);
        $this->forceAction($page($ready), 'startExecution');
        $this->forceAction($page($closing), 'close', ['note' => 'viewer']);
        $this->forceAction($page($gift), 'cancel', ['reason' => 'viewer']);
        $this->forceAction($page($ready), 'recordFunding', ['amount' => 5000]);

        $this->assertSame('donation_received', $gift->refresh()->status->getValue());
        $this->assertSame('country_assigned', $placed->refresh()->status->getValue());
        $this->assertSame('contracted', $ready->refresh()->status->getValue());
        $this->assertSame('inauguration', $closing->refresh()->status->getValue());
        $this->assertEquals(1000, $ready->amount_received);
        $this->assertSame($historyBefore, DB::table('project_status_histories')->count());
    }

    public function test_viewer_is_not_offered_the_next_step_button(): void
    {
        $this->actingAs($this->user(UserRole::Viewer));

        // The header action is hidden; the Next step panel must not offer
        // a button that does nothing when clicked.
        Livewire::test(ViewProject::class, ['record' => $this->project()->getRouteKey()])
            ->assertOk()
            ->assertSee('Choose the location')
            ->assertDontSeeHtml("mountAction('assignCountry')");
    }

    public function test_finance_and_engineering_are_not_offered_start_execution_in_the_next_step_panel(): void
    {
        $project = $this->readyToDrill();

        foreach ([UserRole::Finance, UserRole::Engineering] as $role) {
            $this->actingAs($this->user($role));

            Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
                ->assertOk()
                ->assertActionHidden('startExecution')
                ->assertDontSeeHtml("mountAction('startExecution')");
        }
    }

    public function test_finance_can_record_funds_but_not_move_stages_from_the_project_page(): void
    {
        $project = $this->contracted(price: 1000, received: 500);
        $this->actingAs($this->user(UserRole::Finance));

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->assertOk()
            ->assertActionVisible('recordFunding')
            ->assertActionHidden('startExecution')
            ->assertActionHidden('cancel')
            ->assertActionHidden('edit')
            ->callAction('recordFunding', data: ['amount' => 250])
            ->assertHasNoActionErrors();

        $this->assertEquals(750, $project->refresh()->amount_received);

        $this->settle($project, EngineeringStage::FeasibilityDecision, EngineeringStage::PermitsAndApprovals);
        $this->forceAction(Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()]), 'startExecution');
        $this->assertSame('contracted', $project->refresh()->status->getValue());
    }

    public function test_engineering_sees_no_stage_or_funding_actions_on_the_project_page(): void
    {
        $project = $this->contracted(price: 1000, received: 500);
        $this->actingAs($this->user(UserRole::Engineering));

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->assertOk()
            ->assertActionHidden('recordFunding')
            ->assertActionHidden('startExecution')
            ->assertActionHidden('cancel');
    }

    // =====================================================================
    // Roles on the donations list
    // =====================================================================

    public function test_viewer_and_finance_can_neither_see_nor_call_the_test_donation_buttons(): void
    {
        $this->solarItem();
        $this->artisan('wms:demo-gift')->assertSuccessful();

        foreach ([UserRole::Viewer, UserRole::Finance, UserRole::DonorCare, UserRole::Engineering] as $role) {
            $this->actingAs($this->user($role));

            $list = Livewire::test(ListDonations::class)
                ->assertActionHidden('testDonation')
                ->assertActionHidden('removeTestDonations');

            $this->forceAction($list, 'testDonation', ['item' => SponsorshipItem::value('id'), 'quantity' => 3, 'donor' => 'Intruder']);
            $this->forceAction(Livewire::test(ListDonations::class), 'removeTestDonations');
        }

        $this->assertSame(1, Donation::count());
        $this->assertSame(1, Project::count());
    }

    public function test_viewer_cannot_create_projects_from_a_donation(): void
    {
        $donation = Donation::create([
            'reference' => 'DON-2026-00001', 'donor_name' => 'Ahmed Hassan',
            'quantity' => 2, 'amount' => 3000, 'currency' => 'USD', 'received_at' => now(),
        ]);
        $this->actingAs($this->user(UserRole::Viewer));

        Livewire::test(ListDonations::class)
            ->assertTableActionHidden('createProjects', $donation);
    }

    public function test_create_projects_only_opens_the_projects_still_missing(): void
    {
        $item = $this->solarItem();
        $donation = Donation::create([
            'reference' => 'DON-2026-00001', 'donor_name' => 'Ahmed Hassan', 'sponsorship_item_id' => $item->id,
            'quantity' => 2, 'amount' => 3000, 'currency' => 'USD', 'received_at' => now(),
        ]);
        $this->project('donation_received', ['donation_id' => $donation->id]);
        $this->actingAs($this->admin);

        Livewire::test(ListDonations::class)->callTableAction('createProjects', $donation);

        // A gift for two wells is two projects, not three.
        $this->assertSame(2, Project::where('donation_id', $donation->id)->count());
    }

    public function test_viewer_cannot_open_the_new_partner_or_new_donation_forms(): void
    {
        $this->actingAs($this->user(UserRole::Viewer));

        $this->assertSame(
            ['partners/create' => 403, 'donations/create' => 403],
            [
                'partners/create' => $this->get('/wells/partners/create')->status(),
                'donations/create' => $this->get('/wells/donations/create')->status(),
            ],
        );
    }

    // =====================================================================
    // NextStep and the project page in unusual states
    // =====================================================================

    public function test_next_step_for_a_cancelled_project(): void
    {
        $this->actingAs($this->admin);
        $project = app(CancelProject::class)->handle($this->project(), 'Survey said no');

        $step = NextStep::for($project);
        $this->assertSame('Cancelled', $step->title);
        $this->assertTrue($step->finished);
        $this->assertNull($step->action);
        $this->assertStringContainsString('Survey said no', $step->explanation);

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->assertOk()
            ->assertSee('Cancelled')
            ->assertActionHidden('cancel')
            ->assertActionHidden('assignCountry');
    }

    public function test_a_project_cancelled_at_the_gift_stage_does_not_show_later_milestones_as_done(): void
    {
        $this->actingAs($this->admin);
        $project = app(CancelProject::class)->handle($this->project(), 'Donor withdrew');

        $html = Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])->assertOk()->html();
        $done = substr_count($html, 'wms-tracker__item wms-tracker__item--done');

        // It never got past "Gift received": Country, Contract, Drilling,
        // Construction and Inauguration must not carry a tick.
        $this->assertLessThanOrEqual(1, $done, "A project cancelled at the gift stage shows {$done} milestones as done.");
    }

    public function test_next_step_for_a_closed_project_with_and_without_a_close_date(): void
    {
        $this->actingAs($this->admin);

        $closedNoDate = $this->project('closed', ['closed_at' => null]);
        $step = NextStep::for($closedNoDate);
        $this->assertSame('Closed', $step->title);
        $this->assertTrue($step->finished);
        $this->assertSame('This well is finished.', $step->explanation);
        $this->assertSame(6, NextStep::milestone($closedNoDate));

        $closed = app(CloseProject::class)->handle($this->readyToClose(), 'Done');

        foreach ([$closedNoDate, $closed] as $project) {
            Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
                ->assertOk()
                ->assertSee('Closed')
                ->assertActionHidden('close')
                ->assertActionHidden('recordFunding');
        }
    }

    public function test_closing_a_project_records_its_close_date(): void
    {
        $this->actingAs($this->admin);
        $this->travelTo(now()->setDate(2026, 10, 27)->setTime(12, 0));

        $closed = app(CloseProject::class)->handle($this->readyToClose(), 'Done');

        // CancelProject stamps closed_at; CloseProject must too, or the
        // panel never says "finished since ..." and reports lose the date.
        $this->assertNotNull($closed->closed_at, 'A project closed through CloseProject has no closed_at.');
        $this->assertSame('This well is finished since 27 Oct 2026.', NextStep::for($closed)->explanation);
    }

    public function test_next_step_for_a_contracted_project_with_no_or_zero_contract_amount(): void
    {
        $this->actingAs($this->admin);

        foreach ([null, 0] as $amount) {
            $project = $this->project('contracted', ['contracted_amount' => $amount, 'implementer_id' => $this->partner()->id]);

            $step = NextStep::for($project);
            $this->assertSame('Start drilling', $step->title);
            // No contract price no longer matters: only the gates hold drilling.
            $this->assertSame('startExecution', $step->action);
            $this->assertTrue($step->isBlocked());

            Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
                ->assertOk()
                ->assertSee('Start drilling');
        }
    }

    public function test_next_step_with_no_engineering_stages_agrees_with_the_stage_actions(): void
    {
        $this->actingAs($this->admin);

        $contracted = $this->project('contracted', [
            'contracted_amount' => 1000, 'payment_status' => 'fully_funded', 'implementer_id' => $this->partner()->id,
        ], stages: false);
        $step = NextStep::for($contracted);
        $this->assertTrue($step->isReady());
        $this->assertSame('startExecution', $step->action);
        Livewire::test(ViewProject::class, ['record' => $contracted->getRouteKey()])->assertOk();
        app(StartExecution::class)->handle($contracted);
        $this->assertSame('drilling', $contracted->refresh()->status->getValue());

        $this->assertTrue(NextStep::for($contracted)->isReady());
        Livewire::test(ViewProject::class, ['record' => $contracted->getRouteKey()])->assertOk();

        $inauguration = $this->project('inauguration', [], stages: false);
        $this->assertTrue(NextStep::for($inauguration)->isReady());
        Livewire::test(ViewProject::class, ['record' => $inauguration->getRouteKey()])->assertOk();
        app(CloseProject::class)->handle($inauguration);
        $this->assertSame('closed', $inauguration->refresh()->status->getValue());
    }

    public function test_next_step_for_an_imported_well_matches_what_the_button_will_do(): void
    {
        $this->actingAs($this->admin);

        // An imported well with no gift, partner or contract behind it,
        // already drilling, its post-drilling review never recorded here.
        $project = $this->project('drilling', [
            'entry_source' => 'imported', 'well_type_id' => null, 'contracted_amount' => null,
            'payment_status' => 'fully_funded',
        ]);

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])->assertOk();

        $step = NextStep::for($project);
        $this->assertSame('toConstruction', $step->action);

        // AdvanceProjectStage lets historical wells through without the
        // review; the checklist must not say "not ready" for the same move.
        app(AdvanceProjectStage::class)->handle($project, Construction::class);
        $this->assertSame('construction', $project->refresh()->status->getValue());
        $project->forceFill(['status' => 'drilling'])->save();

        $this->assertTrue($step->isReady(), 'NextStep says the imported well is not ready for construction, but the button moves it.');
    }

    public function test_next_step_for_a_project_stuck_at_partner_assigned(): void
    {
        $this->actingAs($this->admin);
        $project = $this->project('implementer_assigned', ['implementer_id' => $this->partner()->id]);

        $step = NextStep::for($project);
        $this->assertSame('Choose the partner and sign the contract', $step->title);
        $this->assertSame('signContract', $step->action);
        $this->assertSame(1, NextStep::milestone($project));

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->assertOk()
            ->assertActionVisible('signContract')
            ->callAction('signContract', data: ['implementer_id' => $this->partner()->id, 'override_price' => 1000])
            ->assertHasNoActionErrors();

        $this->assertSame('contracted', $project->refresh()->status->getValue());
    }

    public function test_next_step_for_a_project_with_no_country_but_past_the_gift_stage(): void
    {
        $this->actingAs($this->admin);
        $project = $this->project('country_assigned', ['country_id' => null]);

        $this->assertStringNotContainsString('Exception', NextStep::for($project)->explanation);
        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])->assertOk();
    }

    // =====================================================================
    // Project codes
    // =====================================================================

    public function test_the_sequence_continues_after_suffixed_and_other_office_codes(): void
    {
        $this->project('donation_received', ['project_id' => 'P-PK-WSH-2026-00436-2']);
        $this->project('donation_received', ['project_id' => 'P-IH-WSH-2026-00120']);

        $first = app(ProjectIdGenerator::class)->generate(2026);
        $this->assertSame('P-IH-WSH-2026-00437', $first);

        $this->project('donation_received', ['project_id' => $first]);
        $second = app(ProjectIdGenerator::class)->generate(2026);

        $this->assertSame('P-IH-WSH-2026-00438', $second);
        $this->assertNotSame($first, $second);
    }

    public function test_codes_with_underscores_in_place_of_dashes_are_not_counted(): void
    {
        // LIKE treats "_" as a wildcard; this must not be read as 00999.
        $this->project('donation_received', ['project_id' => 'P_IH_WSH_2026_00999']);
        $this->project('donation_received', ['project_id' => 'P-IH-WSH-2026-00007']);

        $this->assertSame('P-IH-WSH-2026-00008', app(ProjectIdGenerator::class)->generate(2026));
    }

    public function test_a_non_numeric_code_in_crs_shape_does_not_restart_the_sequence(): void
    {
        $this->project('donation_received', ['project_id' => 'P-IH-WSH-2026-00001']);
        $this->project('donation_received', ['project_id' => 'P-IH-WSH-2026-00002']);
        // A hand-typed or legacy code that fits the LIKE shape but has no number.
        $this->project('donation_received', ['project_id' => 'P-PK-OLD-2026-X_TMP']);

        $next = app(ProjectIdGenerator::class)->generate(2026);

        $this->assertFalse(Project::where('project_id', $next)->exists(), "Generator returned {$next}, which is already in use.");
        $this->assertSame('P-IH-WSH-2026-00003', $next);
    }

    public function test_the_sequence_restarts_at_the_year_boundary(): void
    {
        $this->project('donation_received', ['project_id' => 'P-IH-WSH-2026-00436']);

        $this->travelTo(now()->setDate(2026, 12, 31)->setTime(23, 59, 59));
        $this->assertSame('P-IH-WSH-2026-00437', app(ProjectIdGenerator::class)->generate());

        $this->travelTo(now()->setDate(2027, 1, 1)->setTime(0, 0, 1));
        $this->assertSame('P-IH-WSH-2027-00001', app(ProjectIdGenerator::class)->generate());
    }

    // =====================================================================
    // Donation references
    // =====================================================================

    public function test_a_gift_after_test_donations_are_removed_gets_a_fresh_reference(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 27)->setTime(10, 0));
        $this->solarItem();

        $this->artisan('wms:demo-gift')->assertSuccessful();      // DON-2026-00001 (test)
        $this->gift(['id' => 9001]);                                // DON-2026-00002 (real)
        TestGift::removeAll();

        $event = $this->gift(['id' => 9002, 'contactName' => 'Fatima Ali']);

        $this->assertSame(VirtuousWebhookEvent::PROCESSED, $event->processing_status);
        $this->assertSame(2, Donation::distinct()->count('reference'));
    }

    public function test_a_gift_dated_last_year_does_not_cause_a_duplicate_reference(): void
    {
        $this->travelTo(now()->setDate(2026, 1, 2)->setTime(9, 0));
        $this->solarItem();

        $this->gift(['id' => 7001, 'giftDate' => '2025-12-31']);
        $event = $this->gift(['id' => 7002, 'giftDate' => '2026-01-02']);

        $this->assertSame(VirtuousWebhookEvent::PROCESSED, $event->processing_status);
        $this->assertSame(2, Donation::count());
    }

    // =====================================================================
    // Gift processing
    // =====================================================================

    public function test_a_redelivered_gift_updates_the_donation_without_new_projects_or_notifications(): void
    {
        $this->solarItem();
        $event = $this->gift(['id' => 555, 'amount' => 1500]);

        $event->forceFill(['payload' => [...$event->payload, 'amount' => 1600, 'quantity' => 3]])->save();
        ProcessVirtuousGift::dispatchSync($event->refresh());

        $this->assertSame(1, Donation::count());
        $this->assertEquals(1600, (float) Donation::sole()->amount);
        $this->assertSame(1, Project::count());
        $this->assertSame(1, $this->operations->notifications()->count());
    }

    public function test_a_gift_with_an_empty_id_does_not_overwrite_another_gift(): void
    {
        $this->solarItem();

        $this->gift(['id' => '', 'contactName' => 'First Donor']);
        $this->gift(['id' => '', 'contactName' => 'Second Donor']);

        $this->assertSame(['First Donor', 'Second Donor'], Donation::orderBy('id')->pluck('donor_name')->all());
        $this->assertSame(2, Project::count());
    }

    public function test_a_gift_without_an_id_never_overwrites_a_hand_entered_donation(): void
    {
        $this->solarItem();
        $handEntered = Donation::create([
            'reference' => 'DON-2026-00001', 'donor_name' => 'Ahmed Hassan',
            'quantity' => 1, 'amount' => 999, 'currency' => 'USD', 'received_at' => now(),
        ]);

        $this->gift(['id' => null, 'contactName' => 'Someone Else', 'amount' => 1500]);

        $handEntered->refresh();
        $this->assertSame('Ahmed Hassan', $handEntered->donor_name);
        $this->assertEquals(999, (float) $handEntered->amount);
        $this->assertSame(2, Donation::count());
    }

    public function test_reprocessing_the_same_event_for_a_gift_without_an_id_does_not_duplicate_it(): void
    {
        // The job has $tries = 3 and does not check whether the event was
        // already processed, so a retry after commit opens everything twice.
        $this->solarItem();
        $event = $this->gift(['contactName' => 'DEMO - Retry']);
        $this->assertSame(VirtuousWebhookEvent::PROCESSED, $event->processing_status);

        ProcessVirtuousGift::dispatchSync($event);

        $this->assertSame(1, Donation::count());
        $this->assertSame(1, Project::count());
    }

    public function test_zero_or_negative_quantity_opens_one_project_for_the_whole_amount(): void
    {
        $this->solarItem();

        $this->gift(['id' => 1, 'quantity' => 0, 'amount' => 1500]);
        $this->gift(['id' => 2, 'quantity' => -3, 'amount' => 1500]);
        $this->gift(['id' => 3, 'quantity' => 'two', 'amount' => 1500]);

        $this->assertSame([1, 1, 1], Donation::orderBy('id')->pluck('quantity')->map(fn ($q) => (int) $q)->all());
        $this->assertSame(3, Project::count());
        Project::all()->each(fn (Project $p) => $this->assertEquals(1500, (float) $p->amount_received));
    }

    public function test_an_unknown_designation_sends_one_notice_to_managers_only(): void
    {
        $finance = $this->user(UserRole::Finance);
        $viewer = $this->user(UserRole::Viewer);
        $donorCare = $this->user(UserRole::DonorCare);

        $event = $this->gift(['id' => 42, 'designation' => ['name' => 'Golden Well (Atlantis)']]);

        $this->assertSame(VirtuousWebhookEvent::IGNORED, $event->processing_status);
        $this->assertSame(0, Donation::count());
        foreach ([$this->admin, $this->operations] as $manager) {
            $this->assertSame('Gift Not Recognised', $manager->notifications()->sole()->data['title']);
        }
        foreach ([$finance, $viewer, $donorCare] as $other) {
            $this->assertSame(0, $other->notifications()->count());
        }
    }

    public function test_an_item_that_opens_no_project_still_records_the_donation(): void
    {
        $this->solarItem(['PK'], createsProject: false, name: 'Water Truck Refill');

        $event = $this->gift(['id' => 77, 'designation' => ['name' => 'Water Truck Refill'], 'quantity' => 4]);

        $this->assertSame(VirtuousWebhookEvent::PROCESSED, $event->processing_status);
        $this->assertSame(4, (int) Donation::sole()->quantity);
        $this->assertSame(0, Project::count());
        $this->assertSame('Recorded only: this item does not open a project.', $this->operations->notifications()->sole()->data['body']);
    }

    // =====================================================================
    // Removing test gifts
    // =====================================================================

    public function test_remove_test_donations_leaves_look_alike_real_donations(): void
    {
        $this->solarItem();
        $realWithId = Donation::create([
            'reference' => 'DON-2026-09001', 'donor_name' => 'DEMO - Real Donor', 'virtuous_gift_id' => 123456,
            'quantity' => 1, 'amount' => 100, 'currency' => 'USD', 'received_at' => now(),
        ]);
        $company = Donation::create([
            'reference' => 'DON-2026-09002', 'donor_name' => 'Demo Company',
            'quantity' => 1, 'amount' => 100, 'currency' => 'USD', 'received_at' => now(),
        ]);
        $noSpace = Donation::create([
            'reference' => 'DON-2026-09003', 'donor_name' => 'DEMO-Corp',
            'quantity' => 1, 'amount' => 100, 'currency' => 'USD', 'received_at' => now(),
        ]);
        $this->project('donation_received', ['donation_id' => $realWithId->id]);

        $this->artisan('wms:demo-gift')->assertSuccessful();

        $this->assertSame(1, TestGift::removeAll());
        $this->assertEqualsCanonicalizing([$realWithId->id, $company->id, $noSpace->id], Donation::pluck('id')->all());
        $this->assertSame(1, Project::count());
    }

    public function test_remove_test_donations_only_removes_what_is_treated_as_a_test(): void
    {
        // isTestDonation() is case-sensitive; the SQL LIKE in donations() is not.
        $lower = Donation::create([
            'reference' => 'DON-2026-09004', 'donor_name' => 'demo - Charity Run',
            'quantity' => 1, 'amount' => 100, 'currency' => 'USD', 'received_at' => now(),
        ]);
        $this->assertFalse(TestGift::isTestDonation($lower));

        TestGift::removeAll();

        $this->assertTrue(Donation::whereKey($lower->id)->exists(), 'A donation not treated as a test anywhere else was deleted as one.');
    }

    public function test_remove_test_donations_takes_every_trace_of_the_test_project(): void
    {
        $this->actingAs($this->operations);
        $project = $this->demoGiftProject();

        app(AssignCountry::class)->handle($project, $this->pakistan());
        app(SignContract::class)->handle($project->refresh(), $this->partner(), overridePrice: 5000);
        app(RecordProjectFunding::class)->handle($project->refresh(), 500);
        $drilling = $project->engineeringStages()->where('stage', EngineeringStage::DrillingAndCompletion->value)->firstOrFail();
        app(SubmitStageDeliverable::class)->handle(
            $drilling,
            StageDeliverableDefinition::where('name', 'Drilling photographs')->firstOrFail(),
            links: ['https://drive.example.com/1'],
        );

        foreach (['contracts', 'project_payments', 'project_documents', 'project_engineering_stages', 'project_status_histories'] as $table) {
            $this->assertGreaterThan(0, DB::table($table)->where('project_id', $project->id)->count(), "Setup: no {$table} rows.");
        }

        Livewire::test(ListDonations::class)
            ->callAction('removeTestDonations')
            ->assertNotified('Removed 1 test donation(s)');

        $this->assertSame(0, Project::count());
        $this->assertSame(0, Donation::count());
        $this->assertSame(0, VirtuousWebhookEvent::count());
        foreach (['contracts', 'project_payments', 'project_documents', 'project_engineering_stages', 'project_status_histories', 'stage_deliverable_submissions'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), "{$table} still has rows.");
        }
    }

    public function test_removing_test_donations_keeps_a_real_projects_reallocation_record(): void
    {
        $this->actingAs($this->operations);
        $testProject = $this->demoGiftProject();
        $real = $this->project('country_assigned');

        app(CancelProject::class)->handle($real, 'Moved to another well', reallocatedTo: $testProject);

        try {
            TestGift::removeAll();
        } catch (Throwable) {
            // Refusing is acceptable; losing the record silently is not.
        }

        $real->refresh();
        $this->assertSame('cancelled', $real->status->getValue());
        $this->assertNotNull($real->reallocated_to_project_id, 'Removing test donations silently erased where a real project\'s funds went.');
    }

    public function test_removing_test_donations_does_not_crash_when_a_real_payment_points_at_one(): void
    {
        $this->actingAs($this->operations);
        $testProject = $this->demoGiftProject();
        $real = $this->contracted(price: 1000, received: 100);

        app(RecordProjectFunding::class)->handle($real, 200, donationId: $testProject->donation_id);

        try {
            TestGift::removeAll();
        } catch (Throwable $e) {
            $this->fail('removeAll() threw: '.$e->getMessage());
        }

        $this->assertSame(1, ProjectPayment::where('project_id', $real->id)->count());
    }

    public function test_the_remove_button_shows_a_message_instead_of_an_error_when_removal_fails(): void
    {
        $this->actingAs($this->operations);
        $testProject = $this->demoGiftProject();
        $real = $this->contracted(price: 1000, received: 100);
        app(RecordProjectFunding::class)->handle($real, 200, donationId: $testProject->donation_id);

        try {
            Livewire::test(ListDonations::class)->callAction('removeTestDonations');
        } catch (Throwable $e) {
            $this->fail('The button raised an error page: '.$e->getMessage());
        }

        $this->assertTrue(true);
    }

    // =====================================================================
    // Notifications
    // =====================================================================

    public function test_a_viewer_never_receives_any_kind_of_notification(): void
    {
        $viewer = $this->user(UserRole::Viewer);
        $notifier = app(TeamNotifier::class);
        $project = $this->contracted();
        $gate = $project->engineeringStages()->where('stage', EngineeringStage::FeasibilityDecision->value)->firstOrFail();

        $notifier->giftReceived(Donation::create([
            'reference' => 'DON-2026-00001', 'donor_name' => 'A', 'quantity' => 1, 'amount' => 1, 'currency' => 'USD', 'received_at' => now(),
        ]), collect([$project]));
        $notifier->giftNotMatched('X', 'Y', 1.0);
        $notifier->stageChanged($project, new Inauguration($project), new Closed($project));
        $notifier->stageChanged($project, new Contracted($project), new Cancelled($project));
        $notifier->fundedForExecution($project);
        $notifier->readyForApproval($gate);
        $notifier->stageRejected($gate, 'Bad survey');

        $this->assertSame(0, $viewer->notifications()->count());
        $this->assertSame(7, $this->operations->notifications()->count());
    }

    public function test_a_user_created_without_a_role_is_a_viewer_and_hears_nothing(): void
    {
        $noRole = User::factory()->create();

        app(TeamNotifier::class)->giftNotMatched('X', null, null);

        $this->assertSame(UserRole::Viewer, $noRole->refresh()->role);
        $this->assertSame(0, $noRole->notifications()->count());
        $this->assertSame(1, $this->operations->notifications()->count());
    }

    /**
     * Donor Care hears that a well was dropped. Its location and its
     * completion come as "Tell the donor" notices, only for a well with a
     * gift (DonorCareNoticesTest), so closing it adds nothing for them.
     */
    public function test_donor_care_hears_about_cancelled_wells_but_not_other_stage_changes(): void
    {
        $donorCare = $this->user(UserRole::DonorCare);
        $finance = $this->user(UserRole::Finance);
        $this->actingAs($this->operations);

        app(AssignCountry::class)->handle($this->project(), $this->pakistan());
        app(CancelProject::class)->handle($this->project('country_assigned'), 'No water');
        app(CloseProject::class)->handle($this->readyToClose());

        $titles = $donorCare->notifications()->get()->pluck('data.title');
        $this->assertCount(1, $titles);
        $this->assertStringEndsWith(': Cancelled', $titles->sole());
        $this->assertSame(0, $finance->notifications()->count());
    }

    public function test_test_project_stage_changes_are_marked_for_everyone_and_reach_the_actor(): void
    {
        $this->actingAs($this->operations);
        $project = $this->demoGiftProject();
        $this->operations->notifications()->delete();
        $this->admin->notifications()->delete();

        app(AssignCountry::class)->handle($project, $this->pakistan());

        foreach ([$this->operations, $this->admin] as $user) {
            $title = $user->notifications()->sole()->data['title'];
            $this->assertStringStartsWith('TEST · P-IH-WSH-', $title);
            $this->assertStringEndsWith(': Location Assigned', $title);
        }
    }

    public function test_real_project_stage_changes_skip_the_actor(): void
    {
        $this->actingAs($this->operations);

        app(AssignCountry::class)->handle($this->project(), $this->pakistan());

        $this->assertSame(0, $this->operations->notifications()->count());
        $this->assertStringStartsNotWith('TEST', $this->admin->notifications()->sole()->data['title']);
    }

    public function test_each_click_produces_exactly_one_stage_notification(): void
    {
        $this->actingAs($this->operations);
        $project = $this->project('country_assigned');

        // Contracting moves through Partner Assigned to Contracted in one click.
        app(SignContract::class)->handle($project, $this->partner(), overridePrice: 1000);
        $this->settle($project, EngineeringStage::FeasibilityDecision, EngineeringStage::PermitsAndApprovals);
        app(StartExecution::class)->handle($project->refresh());

        $stageTitles = $this->admin->notifications()->get()->pluck('data.title')
            ->filter(fn ($t) => str_starts_with($t, $project->project_id.': '))
            ->values()->all();

        // Both are written in the same second, so their order is not fixed.
        $this->assertCount(2, $stageTitles);
        $this->assertEqualsCanonicalizing([$project->project_id.': Contracted', $project->project_id.': Drilling'], $stageTitles);
    }

    public function test_funding_above_the_threshold_is_announced_once_however_many_payments_follow(): void
    {
        $this->actingAs($this->operations);
        $project = $this->contracted(price: 1000, received: 0);

        foreach ([800, 100, 50, 50, 10] as $amount) {
            app(RecordProjectFunding::class)->handle($project->refresh(), $amount);
        }

        $funded = $this->admin->notifications()->get()->filter(fn ($n) => str_ends_with($n->data['title'], 'is funded'));
        $this->assertCount(1, $funded);
    }

    // =====================================================================
    // Restoring CRS codes on imported wells
    // =====================================================================

    public function test_the_restore_migration_skips_collisions_and_odd_notes_and_rolls_back_exactly(): void
    {
        $make = fn (string $id, ?string $note, string $source = 'imported') => $this->project('closed', [
            'project_id' => $id, 'entry_source' => $source, 'entry_note' => $note,
        ], stages: false);

        $holder = $make('P-PK-WSH-2026-00021', null, 'gift');                // already holds the target
        $collides = $make('PAK-CW-2026-0001', 'Imported from CRS. CRS program code: P-PK-WSH-2026-00021. CRS status: completed.');
        $twinA = $make('PAK-CW-2026-0002', 'Imported from CRS. CRS program code: P-PK-WSH-2026-00300. CRS status: completed.');
        $twinB = $make('PAK-CW-2026-0003', 'Imported from CRS. CRS program code: P-PK-WSH-2026-00300. CRS status: completed.');
        $lower = $make('PAK-CW-2026-0004', 'Imported from CRS. CRS program code: p-pk-wsh-2026-00400. CRS status: completed.');
        $noDot = $make('PAK-CW-2026-0005', 'Imported from CRS. CRS program code: P-PK-WSH-2026-00500');
        $nullNote = $make('PAK-CW-2026-0006', null);
        $oneOfOne = $make('PAK-CW-2026-0007', 'Imported from CRS. CRS program code: P-PK-WSH-2026-00700. CRS status: completed. Well 1 of 1.');
        $third = $make('GHA-CW-2024-0008', "Imported from CRS. CRS program code: P-IH-WSH-2024-00800. CRS status: completed. Well 3 of 3. Programme: O'Brien & Sons (50% \"match\").");
        $manual = $make('PAK-CW-2026-0009', 'Imported from CRS. CRS program code: P-PK-WSH-2026-00900. CRS status: completed.', 'manual');

        $all = [$holder, $collides, $twinA, $twinB, $lower, $noDot, $nullNote, $oneOfOne, $third, $manual];
        $before = collect($all)->mapWithKeys(fn (Project $p) => [$p->id => [$p->project_id, $p->entry_note]])->all();

        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame('P-PK-WSH-2026-00021', $holder->refresh()->project_id);
        $this->assertSame('PAK-CW-2026-0001', $collides->refresh()->project_id);
        $this->assertSame('P-PK-WSH-2026-00300', $twinA->refresh()->project_id);
        $this->assertSame('PAK-CW-2026-0003', $twinB->refresh()->project_id);   // collides with its twin
        $this->assertSame('PAK-CW-2026-0004', $lower->refresh()->project_id);
        $this->assertSame('PAK-CW-2026-0005', $noDot->refresh()->project_id);
        $this->assertSame('PAK-CW-2026-0006', $nullNote->refresh()->project_id);
        $this->assertSame('P-PK-WSH-2026-00700', $oneOfOne->refresh()->project_id);
        $this->assertSame('P-IH-WSH-2024-00800-3', $third->refresh()->project_id);
        $this->assertSame('PAK-CW-2026-0009', $manual->refresh()->project_id);
        $this->assertSame(1, substr_count((string) $third->entry_note, 'Earlier WMS ID'));

        $this->migration()->down();

        $after = collect($all)->mapWithKeys(fn (Project $p) => [$p->id => [$p->refresh()->project_id, $p->entry_note]])->all();
        $this->assertSame($before, $after);
    }

    public function test_the_restore_migration_rolls_back_after_new_projects_were_coded(): void
    {
        $imported = $this->project('closed', [
            'project_id' => 'PAK-CW-2026-0262', 'entry_source' => 'imported',
            'entry_note' => 'Imported from CRS. CRS program code: P-IH-WSH-2026-00500. CRS status: completed.',
        ], stages: false);

        $this->migration()->up();
        $this->assertSame('P-IH-WSH-2026-00500', $imported->refresh()->project_id);

        // New gifts after the migration continue from the imported code.
        $next = app(ProjectIdGenerator::class)->generate(2026);
        $this->assertSame('P-IH-WSH-2026-00501', $next);
        $this->project('donation_received', ['project_id' => $next]);

        $this->migration()->down();

        $this->assertSame('PAK-CW-2026-0262', $imported->refresh()->project_id);
        $this->assertSame('Imported from CRS. CRS program code: P-IH-WSH-2026-00500. CRS status: completed.', $imported->entry_note);
        $this->assertTrue(Project::where('project_id', 'P-IH-WSH-2026-00501')->exists());
    }

    // =====================================================================
    // Dashboard notifications widget
    // =====================================================================

    public function test_the_widget_shows_only_the_users_own_notifications_and_mark_all_read_is_scoped(): void
    {
        $finance = $this->user(UserRole::Finance);
        $this->actingAs($this->admin);
        $this->contracted(price: 1000, received: 0);
        app(TeamNotifier::class)->giftNotMatched('Only managers see this', null, null);
        app(RecordProjectFunding::class)->handle(Project::sole(), 900);

        $this->assertGreaterThan(0, $this->operations->unreadNotifications()->count());
        $financeUnread = $finance->unreadNotifications()->count();
        $this->assertSame(1, $financeUnread);

        $this->actingAs($this->operations);
        Livewire::test(LatestNotifications::class)
            ->assertSee('Only managers see this')
            ->assertTableActionVisible('markAllRead')
            ->callTableAction('markAllRead');

        $this->assertSame(0, $this->operations->unreadNotifications()->count());
        $this->assertSame($financeUnread, $finance->unreadNotifications()->count());

        $this->actingAs($finance);
        Livewire::test(LatestNotifications::class)
            ->assertDontSee('Only managers see this')
            ->assertSee('is funded');

        $this->actingAs($this->operations);
        Livewire::test(LatestNotifications::class)->assertTableActionHidden('markAllRead');
    }

    // =====================================================================
    // Partners screen
    // =====================================================================

    public function test_the_partners_screen_opens_for_every_role_and_the_old_url_is_gone(): void
    {
        foreach (UserRole::cases() as $role) {
            if ($role->isPartner()) {
                continue; // Kept out of the partner list; see PartnerAccessTest.
            }

            $this->actingAs($this->user($role));

            $this->get('/wells/partners')->assertOk()->assertSeeText('Partners');
            $this->get('/wells/implementers')->assertNotFound();
        }
    }
}

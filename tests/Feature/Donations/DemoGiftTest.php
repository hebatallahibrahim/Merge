<?php

declare(strict_types=1);

namespace Tests\Feature\Donations;

use App\Domain\Donation\Models\Donation;
use App\Domain\Integration\Client\FakeVirtuousClient;
use App\Domain\Integration\Contracts\VirtuousClient;
use App\Domain\Integration\Models\VirtuousWebhookEvent;
use App\Domain\Project\Actions\AssignCountry;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Domain\Project\States\CountryAssigned;
use App\Domain\Project\States\DonationReceived;
use App\Domain\Sponsorship\Models\SponsorshipItem;
use App\Enums\UserRole;
use App\Filament\Resources\Donations\Pages\ListDonations;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Jobs\ProcessVirtuousGift;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The demo gift goes through the real webhook, and the two problems it
 * turned up: gifts without an ID overwriting hand-entered donations, and
 * redelivered gifts opening their projects twice.
 */
class DemoGiftTest extends TestCase
{
    use RefreshDatabase;

    private User $operations;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class]);
        $this->operations = User::factory()->create(['role' => UserRole::Operations]);

        $item = SponsorshipItem::create([
            'external_name' => 'Solar Well (Pakistan or Ghana)',
            'donor_price' => 4559.42,
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'creates_project' => true,
            'is_active' => true,
        ]);
        $item->countries()->attach(Country::whereIn('iso_code', ['PK', 'GH'])->pluck('id'));
    }

    public function test_a_demo_gift_arrives_through_the_webhook_and_opens_its_projects(): void
    {
        $crm = new FakeVirtuousClient;
        $this->app->instance(VirtuousClient::class, $crm);
        config(['services.virtuous.webhook_secret' => 'shared-secret']);

        $this->artisan('wms:demo-gift', ['--quantity' => 2])
            ->expectsOutputToContain('Gift received')
            ->assertSuccessful();

        $event = VirtuousWebhookEvent::sole();
        $this->assertTrue($event->signature_valid);
        $this->assertSame(VirtuousWebhookEvent::PROCESSED, $event->processing_status);

        $donation = Donation::sole();
        $this->assertSame('DEMO - Test Donor', $donation->donor_name);
        $this->assertNull($donation->virtuous_gift_id);
        $this->assertEquals(9118.84, (float) $donation->amount);

        $this->assertSame(2, Project::where('donation_id', $donation->id)->whereNull('country_id')->count());
        $this->assertSame(1, $this->operations->notifications()->count());
        $this->assertSame([], $crm->calls);
    }

    public function test_cleanup_removes_demo_gifts_but_nothing_else(): void
    {
        $real = Donation::create([
            'reference' => 'DON-2026-00001', 'donor_name' => 'Ahmed Hassan',
            'quantity' => 1, 'amount' => 100, 'currency' => 'USD', 'received_at' => now(),
        ]);

        $this->artisan('wms:demo-gift')->assertSuccessful();
        $this->artisan('wms:demo-gift', ['--cleanup' => true])->assertSuccessful();

        $this->assertSame([$real->id], Donation::pluck('id')->all());
        $this->assertSame(0, Project::count());
        $this->assertSame(0, VirtuousWebhookEvent::count());
    }

    public function test_a_gift_without_an_id_never_overwrites_a_hand_entered_donation(): void
    {
        $handEntered = Donation::create([
            'reference' => 'DON-2026-00001', 'donor_name' => 'Ahmed Hassan',
            'quantity' => 3, 'amount' => 13678.26, 'currency' => 'USD', 'received_at' => now(),
        ]);

        $this->artisan('wms:demo-gift')->assertSuccessful();

        $this->assertSame('Ahmed Hassan', $handEntered->refresh()->donor_name);
        $this->assertSame(2, Donation::count());
    }

    public function test_a_redelivered_gift_does_not_open_its_projects_twice(): void
    {
        $event = VirtuousWebhookEvent::create([
            'event_type' => 'Gift.Created',
            'payload' => [
                'id' => 555, 'contactName' => 'Ahmed Hassan', 'amount' => 4559.42, 'quantity' => 1,
                'designation' => ['name' => 'Solar Well (Pakistan or Ghana)'],
            ],
            'received_at' => now(),
        ]);

        ProcessVirtuousGift::dispatchSync($event);
        $reference = Donation::sole()->reference;
        ProcessVirtuousGift::dispatchSync($event->refresh());

        $this->assertSame(1, Donation::count());
        $this->assertSame($reference, Donation::sole()->reference);
        $this->assertSame(1, Project::count());
    }

    public function test_the_test_donation_button_opens_projects_and_notifies_the_person_who_sent_it(): void
    {
        $this->withoutVite();
        $colleague = User::factory()->create(['role' => UserRole::Operations]);
        $this->actingAs($this->operations);

        Livewire::test(ListDonations::class)
            ->callAction('testDonation', data: [
                'item' => SponsorshipItem::value('id'),
                'quantity' => 2,
                'donor' => 'Fatima Ali',
                'dedication' => 'For our mother',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Test Donation Received')
            // The bell refreshes at once instead of waiting for its next poll.
            ->assertDispatched('databaseNotificationsSent');

        $donation = Donation::sole();
        $this->assertSame('DEMO - Fatima Ali', $donation->donor_name);
        $this->assertSame(2, Project::where('donation_id', $donation->id)->count());

        // The sender sees it arrive, and everyone can tell it is a test.
        foreach ([$this->operations, $colleague] as $user) {
            $this->assertStringStartsWith('TEST · New gift', $user->notifications()->sole()->data['title']);
        }
    }

    public function test_a_test_donation_can_come_with_or_without_the_donors_country(): void
    {
        $this->withoutVite();
        $this->actingAs($this->operations);
        $pakistan = Country::where('iso_code', 'PK')->firstOrFail();

        Livewire::test(ListDonations::class)
            ->callAction('testDonation', data: [
                'item' => SponsorshipItem::value('id'), 'quantity' => 1, 'donor' => 'Chose', 'placed' => 'yes', 'country_id' => $pakistan->id,
            ])
            ->assertHasNoActionErrors()
            ->callAction('testDonation', data: [
                'item' => SponsorshipItem::value('id'), 'quantity' => 1, 'donor' => 'Did not', 'placed' => 'no',
            ])
            ->assertHasNoActionErrors();

        $chose = Project::whereHas('donation', fn ($q) => $q->where('donor_name', 'DEMO - Chose'))->sole();
        $this->assertSame($pakistan->id, $chose->country_id);
        // Placed, not left at Gift received asking for a location it has.
        $this->assertInstanceOf(CountryAssigned::class, $chose->status);
        $this->assertDatabaseHas('project_status_histories', ['project_id' => $chose->id, 'to_status' => 'country_assigned']);
        $this->assertSame(AssignCountry::DIRECT, $chose->country_assignment_method);
        $this->assertSame($pakistan->id, $chose->donation->preferred_country_id);

        $didNot = Project::whereHas('donation', fn ($q) => $q->where('donor_name', 'DEMO - Did not'))->sole();
        $this->assertNull($didNot->country_id);
        $this->assertInstanceOf(DonationReceived::class, $didNot->status);
    }

    public function test_a_gift_for_a_one_country_item_opens_already_placed(): void
    {
        $item = SponsorshipItem::create([
            'external_name' => 'Hand Pump (Pakistan)',
            'donor_price' => 1000,
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'creates_project' => true,
            'is_active' => true,
        ]);
        $item->countries()->attach(Country::where('iso_code', 'PK')->value('id'));

        $event = VirtuousWebhookEvent::create([
            'event_type' => 'Gift.Created',
            'payload' => ['id' => 888, 'contactName' => 'Ahmed Hassan', 'amount' => 1000, 'designation' => ['name' => 'Hand Pump (Pakistan)']],
            'received_at' => now(),
        ]);

        ProcessVirtuousGift::dispatchSync($event);

        $project = Project::sole();
        $this->assertInstanceOf(CountryAssigned::class, $project->status);
        $this->assertSame('PK', $project->country->iso_code);
    }

    public function test_choose_location_shows_a_country_already_on_the_project(): void
    {
        $this->withoutVite();
        $this->actingAs($this->operations);
        $this->artisan('wms:demo-gift')->assertSuccessful();

        // Opened before gifts with a country moved on by themselves.
        $project = Project::sole();
        $project->forceFill(['country_id' => Country::where('iso_code', 'GH')->value('id'), 'country_assignment_method' => AssignCountry::DIRECT])->save();

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->mountAction('assignCountry')
            ->assertActionDataSet(['country_id' => $project->country_id, 'method' => AssignCountry::DIRECT]);
    }

    public function test_a_real_gift_cannot_place_itself_through_the_test_country_field(): void
    {
        $event = VirtuousWebhookEvent::create([
            'event_type' => 'Gift.Created',
            'payload' => [
                'id' => 777, 'contactName' => 'Ahmed Hassan', 'amount' => 4559.42, 'quantity' => 1,
                'designation' => ['name' => 'Solar Well (Pakistan or Ghana)'],
                'preferredCountryId' => Country::where('iso_code', 'PK')->value('id'),
            ],
            'received_at' => now(),
        ]);

        ProcessVirtuousGift::dispatchSync($event);

        $this->assertNull(Project::sole()->country_id);
    }

    public function test_steps_on_a_test_project_are_notified_to_the_person_taking_them(): void
    {
        $this->actingAs($this->operations);
        $this->artisan('wms:demo-gift')->assertSuccessful();

        app(AssignCountry::class)->handle(Project::sole(), Country::where('iso_code', 'PK')->firstOrFail());

        $titles = $this->operations->notifications()->get()->pluck('data.title');

        $this->assertTrue($titles->contains(fn (string $t) => str_starts_with($t, 'TEST · P-IH-WSH-') && str_ends_with($t, ': Location Assigned')));
    }

    public function test_the_testing_menu_is_off_when_test_tools_are_switched_off(): void
    {
        $this->withoutVite();
        config(['wms.test_tools' => false]);
        $this->actingAs($this->operations);
        $this->artisan('wms:demo-gift')->assertSuccessful();

        Livewire::test(ListDonations::class)
            ->assertActionHidden('testDonation')
            ->assertActionHidden('removeTestDonations')
            ->assertDontSee('Testing');
    }

    public function test_only_project_managers_see_the_test_buttons_and_removal_clears_them(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->create(['role' => UserRole::Viewer]));
        Livewire::test(ListDonations::class)->assertActionHidden('testDonation');

        $this->actingAs($this->operations);
        Livewire::test(ListDonations::class)
            ->assertActionVisible('testDonation')
            ->assertActionHidden('removeTestDonations');

        $this->artisan('wms:demo-gift')->assertSuccessful();

        Livewire::test(ListDonations::class)
            ->callAction('removeTestDonations')
            ->assertNotified('Removed 1 test donation(s)');

        $this->assertSame(0, Donation::count());
        $this->assertSame(0, Project::count());
    }

    public function test_an_unknown_item_is_refused(): void
    {
        $this->artisan('wms:demo-gift', ['--item' => 'No such item'])->assertFailed();

        $this->assertSame(0, Donation::count());
    }
}

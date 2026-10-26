<?php

declare(strict_types=1);

namespace Tests\Feature\Donations;

use App\Domain\Donation\Models\Donation;
use App\Domain\Integration\Client\FakeVirtuousClient;
use App\Domain\Integration\Contracts\VirtuousClient;
use App\Domain\Integration\Models\VirtuousWebhookEvent;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Domain\Sponsorship\Models\SponsorshipItem;
use App\Enums\UserRole;
use App\Jobs\ProcessVirtuousGift;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_an_unknown_item_is_refused(): void
    {
        $this->artisan('wms:demo-gift', ['--item' => 'No such item'])->assertFailed();

        $this->assertSame(0, Donation::count());
    }
}

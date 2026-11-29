<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Integration\Client\FakeVirtuousClient;
use App\Domain\Integration\Contracts\VirtuousClient;
use App\Domain\Integration\Models\VirtuousWebhookEvent;
use App\Domain\Project\Actions\AssignCountry;
use App\Domain\Project\Actions\RecordProjectFunding;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Domain\Project\States\ImplementerAssigned;
use App\Domain\Sponsorship\Models\SponsorshipItem;
use App\Enums\UserRole;
use App\Filament\Resources\Implementers\ImplementerResource;
use App\Filament\Widgets\LatestNotifications;
use App\Jobs\ProcessVirtuousGift;
use App\Models\User;
use App\Notifications\TeamNotifier;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Who hears about what: new gifts, gifts nobody recognised, stage
 * changes and funding reaching the execution threshold.
 */
class TeamNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private User $operations;

    private User $colleague;

    private User $finance;

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class, StageDeliverableSeeder::class]);

        $this->operations = User::factory()->create(['role' => UserRole::Operations]);
        $this->colleague = User::factory()->create(['role' => UserRole::Operations]);
        $this->finance = User::factory()->create(['role' => UserRole::Finance]);
        $this->viewer = User::factory()->create(['role' => UserRole::Viewer]);
    }

    private function gift(string $designation, int $quantity = 1): VirtuousWebhookEvent
    {
        $event = VirtuousWebhookEvent::create([
            'event_type' => 'gift.created',
            'payload' => [
                'id' => random_int(1000, 999999),
                'contactName' => 'Ahmed Hassan',
                'amount' => 1500,
                'quantity' => $quantity,
                'designation' => ['name' => $designation],
            ],
            'received_at' => now(),
        ]);

        ProcessVirtuousGift::dispatchSync($event);

        return $event;
    }

    private function solarWellItem(): SponsorshipItem
    {
        $item = SponsorshipItem::create([
            'external_name' => 'Solar Well (Pakistan)',
            'donor_price' => 1500,
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'creates_project' => true,
            'is_active' => true,
        ]);

        $item->countries()->attach(Country::where('iso_code', 'PK')->value('id'));

        return $item;
    }

    private function project(): Project
    {
        $project = Project::create([
            'project_id' => 'PEN-SW-2026-9001',
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'status' => 'donation_received',
            'payment_status' => 'not_funded',
            'amount_received' => 0,
            'contracted_amount' => 1000,
            'entry_source' => 'gift',
        ]);

        app(InitialiseEngineeringStages::class)->handle($project);

        return $project->refresh();
    }

    public function test_a_new_gift_is_announced_to_those_who_place_it(): void
    {
        $this->solarWellItem();

        $this->gift('Solar Well (Pakistan)', quantity: 2);

        $notification = $this->operations->notifications()->sole();
        $this->assertStringStartsWith('New gift DON-', $notification->data['title']);
        $this->assertSame('2 project(s) opened in Pakistan.', $notification->data['body']);

        $this->assertSame(0, $this->finance->notifications()->count());
        $this->assertSame(0, $this->viewer->notifications()->count());
    }

    public function test_a_redelivered_gift_is_not_announced_twice(): void
    {
        $this->solarWellItem();
        $event = $this->gift('Solar Well (Pakistan)');

        ProcessVirtuousGift::dispatchSync($event->refresh());

        $this->assertSame(1, $this->operations->notifications()->count());
    }

    public function test_a_gift_nobody_recognises_is_not_lost_silently(): void
    {
        $event = $this->gift('Solar Well (Narnia)');

        $this->assertSame(VirtuousWebhookEvent::IGNORED, $event->refresh()->processing_status);
        $this->assertSame(0, Project::count());

        $notification = $this->operations->notifications()->sole();
        $this->assertSame('Gift not recognised', $notification->data['title']);
        $this->assertStringContainsString('Solar Well (Narnia)', $notification->data['body']);
    }

    public function test_a_stage_change_reaches_colleagues_once_but_not_the_person_who_made_it(): void
    {
        $this->actingAs($this->operations);
        $project = $this->project();

        app(AssignCountry::class)->handle($project, Country::where('iso_code', 'PK')->firstOrFail());

        $this->assertSame(0, $this->operations->notifications()->count());
        $this->assertSame(1, $this->colleague->notifications()->count());
        $this->assertStringEndsWith(': Location Assigned', $this->colleague->notifications()->sole()->data['title']);
        $this->assertSame(0, $this->viewer->notifications()->count());
    }

    public function test_the_payment_that_crosses_the_threshold_is_announced_once(): void
    {
        $this->actingAs($this->operations);
        $project = $this->project();

        app(RecordProjectFunding::class)->handle($project, 300);   // 30%
        app(RecordProjectFunding::class)->handle($project, 450);   // 75%, crosses 70%
        app(RecordProjectFunding::class)->handle($project, 250);   // 100%

        $funded = fn (User $u) => $u->notifications->filter(
            fn ($n) => str_ends_with($n->data['title'], 'is funded'),
        )->count();

        $this->assertSame(1, $funded($this->colleague->fresh()));
        $this->assertSame(1, $funded($this->finance->fresh()));
    }

    public function test_each_stage_change_reaches_the_crm_once(): void
    {
        // Phase two: the push is off by default, switched on here to test it.
        config(['services.virtuous.push_enabled' => true]);

        $crm = new FakeVirtuousClient;
        $this->app->instance(VirtuousClient::class, $crm);
        $this->actingAs($this->operations);

        $this->solarWellItem();
        $this->gift('Solar Well (Pakistan)');
        $project = Project::sole();
        $project->forceFill(['status' => 'donation_received', 'country_id' => null])->save();

        app(AssignCountry::class)->handle($project, Country::where('iso_code', 'PK')->firstOrFail());

        $this->assertCount(1, collect($crm->calls)->where('method', 'updateProject'));
    }

    public function test_the_crm_keeps_its_original_wording_for_partner_assigned(): void
    {
        $state = new ImplementerAssigned(new Project);

        $this->assertSame('Partner Assigned', $state->label());
        $this->assertSame('Implementer Assigned', $state->crmLabel());
    }

    public function test_partners_screen_is_called_partners(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Administrator]));

        $this->assertStringEndsWith('/wells/partners', ImplementerResource::getUrl('index'));

        // Visible text only: the class names in Livewire's markup still say Implementer.
        $this->get(ImplementerResource::getUrl('index'))
            ->assertOk()
            ->assertSeeText('Partners')
            ->assertSeeText('New partner')
            ->assertDontSeeText('Implementers');
    }

    public function test_notifications_arrive_without_a_queue_worker(): void
    {
        config(['queue.default' => 'database']);

        app(TeamNotifier::class)->giftNotMatched('Mystery item', null, null);

        $this->assertSame(1, $this->operations->notifications()->count());
    }

    public function test_the_dashboard_lists_the_users_own_notifications(): void
    {
        app(TeamNotifier::class)->giftNotMatched('Mystery item', 'A donor', 50);

        $this->actingAs($this->operations);

        Livewire::test(LatestNotifications::class)
            ->assertSee('Gift not recognised')
            ->assertSee('Mystery item');

        $this->actingAs($this->finance);

        Livewire::test(LatestNotifications::class)
            ->assertDontSee('Gift not recognised')
            ->assertSee('No notifications yet');
    }
}

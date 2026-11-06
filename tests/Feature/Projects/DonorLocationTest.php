<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Domain\Donation\Models\Donation;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Project\Actions\AssignCountry;
use App\Domain\Project\Actions\RequestDonorLocation;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\LocationRequest;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\Region;
use App\Domain\Project\Models\WellType;
use App\Domain\Project\States\CountryAssigned;
use App\Domain\Project\States\DonationReceived;
use App\Enums\UserRole;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Mail\ChooseLocationMail;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The client's request of 6 November 2026: a gift without a country gets
 * a "choose location" email, and the donor's answer places the well.
 */
class DonorLocationTest extends TestCase
{
    use RefreshDatabase;

    private User $ops;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(ReferenceDataSeeder::class);
        Mail::fake();

        $this->ops = User::factory()->create(['role' => UserRole::Operations]);
    }

    private function gift(?string $email = null): Project
    {
        $donation = Donation::create([
            'reference' => 'DON-T-'.uniqid(),
            'donor_name' => 'Amina Yusuf',
            'donor_email' => $email,
            'amount' => 5000,
            'received_at' => now(),
        ]);

        return Project::create([
            'project_id' => 'P-T-'.uniqid(),
            'donation_id' => $donation->id,
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'status' => 'donation_received',
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
        ]);
    }

    /** A country where an active partner builds, so the donor is offered it. */
    private function buildable(): Country
    {
        return Implementer::where('is_active', true)
            ->whereHas('countries', fn ($q) => $q->where('country_implementer.is_active', true)->where('countries.is_active', true))
            ->firstOrFail()
            ->countries()->where('countries.is_active', true)->wherePivot('is_active', true)->firstOrFail();
    }

    private function send(Project $project, string $email = 'donor@example.test'): LocationRequest
    {
        $this->actingAs($this->ops);

        return app(RequestDonorLocation::class)->handle($project, $email);
    }

    public function test_the_team_sends_the_email_from_the_project_page(): void
    {
        $project = $this->gift('amina@example.test');
        $this->actingAs($this->ops);

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->assertActionVisible('requestLocation')
            ->callAction('requestLocation', ['email' => 'heba@example.test'])
            ->assertHasNoActionErrors();

        $request = $project->locationRequests()->firstOrFail();
        $this->assertSame('heba@example.test', $request->email);
        $this->assertSame($this->ops->id, $request->sent_by);
        $this->assertTrue($request->expires_at->between(now()->addDays(29), now()->addDays(31)));

        Mail::assertSent(ChooseLocationMail::class, fn (ChooseLocationMail $m) => $m->hasTo('heba@example.test'));
    }

    public function test_the_email_carries_a_button_to_the_choice_page(): void
    {
        $request = $this->send($this->gift());

        $html = (new ChooseLocationMail($request))->render();

        $this->assertStringContainsString(route('donor-location.show', $request->token), $html);
        $this->assertStringContainsString('Choose the location', $html);
        $this->assertStringContainsString('Dear Amina Yusuf', $html);
    }

    public function test_the_email_is_not_offered_once_the_well_has_a_country(): void
    {
        $project = $this->gift();
        $this->actingAs($this->ops);
        app(AssignCountry::class)->handle($project, $this->buildable());

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->assertActionHidden('requestLocation');
    }

    public function test_a_viewer_cannot_send_it(): void
    {
        $project = $this->gift();
        $this->actingAs(User::factory()->create(['role' => UserRole::Viewer]));

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->assertActionHidden('requestLocation');
    }

    public function test_the_first_email_fills_the_donation_email(): void
    {
        $project = $this->gift();
        $this->send($project, 'first@example.test');

        $this->assertSame('first@example.test', $project->donation->refresh()->donor_email);
    }

    public function test_the_donor_chooses_and_the_well_is_placed(): void
    {
        $project = $this->gift();
        $request = $this->send($project);
        $country = $this->buildable();
        $region = Region::firstOrCreate(['country_id' => $country->id, 'name' => 'Test Province']);

        auth()->logout();

        $this->get(route('donor-location.show', $request->token))
            ->assertOk()
            ->assertSee('Where should your well be built?')
            ->assertSee($country->name)
            ->assertSee('Test Province');

        $this->post(route('donor-location.store', $request->token), [
            'country_id' => $country->id,
            'region_id' => $region->id,
        ])->assertOk()->assertSee('your choice is saved');

        $project->refresh();
        $this->assertInstanceOf(CountryAssigned::class, $project->status);
        $this->assertSame($country->id, $project->country_id);
        $this->assertSame($region->id, $project->region_id);
        $this->assertSame(AssignCountry::DIRECT, $project->country_assignment_method);
        $this->assertNotNull($request->refresh()->used_at);

        $this->assertDatabaseHas('project_status_histories', [
            'project_id' => $project->id,
            'note' => 'Chosen by the donor from the email sent to donor@example.test.',
        ]);

        $this->assertTrue($this->ops->notifications()->where('data', 'like', '%Donor chose the location%')->exists());
    }

    public function test_the_link_works_only_once(): void
    {
        $request = $this->send($this->gift());
        $country = $this->buildable();

        $this->post(route('donor-location.store', $request->token), ['country_id' => $country->id])->assertOk();

        $this->get(route('donor-location.show', $request->token))->assertOk()->assertSee('already saved');
        $this->post(route('donor-location.store', $request->token), ['country_id' => $country->id])
            ->assertOk()->assertSee('already saved');
    }

    public function test_an_expired_link_does_nothing(): void
    {
        $project = $this->gift();
        $request = $this->send($project);
        $this->travel(LocationRequest::VALID_DAYS + 1)->days();

        $this->get(route('donor-location.show', $request->token))->assertOk()->assertSee('expired');
        $this->post(route('donor-location.store', $request->token), ['country_id' => $this->buildable()->id])
            ->assertOk()->assertSee('expired');

        $this->assertInstanceOf(DonationReceived::class, $project->refresh()->status);
    }

    public function test_sending_again_closes_the_earlier_link(): void
    {
        $project = $this->gift();
        $old = $this->send($project, 'old@example.test');
        $new = $this->send($project, 'new@example.test');

        $this->get(route('donor-location.show', $old->token))->assertSee('expired');
        $this->get(route('donor-location.show', $new->token))->assertSee('Where should your well be built?');
    }

    public function test_the_link_closes_when_the_team_places_the_well_first(): void
    {
        $project = $this->gift();
        $request = $this->send($project);
        app(AssignCountry::class)->handle($project, $this->buildable());

        $this->get(route('donor-location.show', $request->token))->assertOk()->assertSee('already been chosen');
    }

    public function test_a_country_nobody_builds_in_is_refused(): void
    {
        $project = $this->gift();
        $request = $this->send($project);
        $nowhere = Country::create(['name' => 'Nowhere', 'iso_code' => 'NW', 'is_active' => true]);

        $this->get(route('donor-location.show', $request->token))->assertDontSee('Nowhere');

        $this->from(route('donor-location.show', $request->token))
            ->post(route('donor-location.store', $request->token), ['country_id' => $nowhere->id])
            ->assertRedirect(route('donor-location.show', $request->token))
            ->assertSessionHasErrors('country_id');

        $this->assertInstanceOf(DonationReceived::class, $project->refresh()->status);
    }

    public function test_an_unknown_link_is_not_found(): void
    {
        $this->get('/choose-location/not-a-real-token')->assertNotFound();
    }
}

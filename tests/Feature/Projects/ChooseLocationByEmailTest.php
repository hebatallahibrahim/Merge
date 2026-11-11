<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Domain\Donation\Models\Donation;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Project\Actions\AssignCountry;
use App\Domain\Project\Actions\RequestLocationByEmail;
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
 * The client's request of 6 November 2026: a gift without a country can
 * be sent to a partner or one of the charity's offices, who choose the
 * location from an email, and their answer places the well.
 */
class ChooseLocationByEmailTest extends TestCase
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

    private function gift(): Project
    {
        $donation = Donation::create([
            'reference' => 'DON-T-'.uniqid(),
            'donor_name' => 'Amina Yusuf',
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

    /** A partner that builds in at least one active country. */
    private function partner(): Implementer
    {
        return Implementer::where('is_active', true)
            ->whereHas('countries', fn ($q) => $q->where('country_implementer.is_active', true)->where('countries.is_active', true))
            ->firstOrFail();
    }

    private function buildable(?Implementer $partner = null): Country
    {
        return ($partner ?? $this->partner())->countries()
            ->where('countries.is_active', true)->wherePivot('is_active', true)->firstOrFail();
    }

    private function send(Project $project, string $email = 'office@example.test', ?Implementer $partner = null): LocationRequest
    {
        $this->actingAs($this->ops);

        return app(RequestLocationByEmail::class)->handle($project, $email, $partner);
    }

    public function test_the_team_sends_it_to_a_partner_with_its_email_filled_in(): void
    {
        $project = $this->gift();
        $partner = $this->partner();
        $partner->forceFill(['contact_email' => 'field@partner.test'])->save();
        $this->actingAs($this->ops);

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->assertActionVisible('assignCountry')
            ->mountAction('assignCountry')
            ->setActionData(['how' => 'email', 'implementer_id' => (string) $partner->id])
            ->assertActionDataSet(['email' => 'field@partner.test'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $request = $project->locationRequests()->firstOrFail();
        $this->assertSame('field@partner.test', $request->email);
        $this->assertSame($partner->id, $request->implementer_id);
        $this->assertSame($this->ops->id, $request->sent_by);
        $this->assertTrue($request->expires_at->between(now()->addDays(29), now()->addDays(31)));

        Mail::assertSent(ChooseLocationMail::class, fn (ChooseLocationMail $m) => $m->hasTo('field@partner.test'));
    }

    public function test_the_team_sends_it_to_an_office_by_typing_the_address(): void
    {
        $project = $this->gift();
        $this->actingAs($this->ops);

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->callAction('assignCountry', ['how' => 'email', 'email' => 'karachi@office.test'])
            ->assertHasNoActionErrors();

        $this->assertNull($project->locationRequests()->firstOrFail()->implementer_id);
        Mail::assertSent(ChooseLocationMail::class, fn (ChooseLocationMail $m) => $m->hasTo('karachi@office.test'));
        // Sending the email does not place the well; the answer does.
        $this->assertInstanceOf(DonationReceived::class, $project->refresh()->status);
    }

    public function test_choose_location_opens_on_entering_it_here(): void
    {
        $project = $this->gift();
        $this->actingAs($this->ops);

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->mountAction('assignCountry')
            ->assertActionDataSet(['how' => 'manual', 'method' => AssignCountry::BY_MANAGER, 'country_id' => null])
            ->setActionData(['country_id' => $this->buildable()->id])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertInstanceOf(CountryAssigned::class, $project->refresh()->status);
        Mail::assertNothingSent();
    }

    public function test_while_testing_the_emails_link_opens_from_the_project(): void
    {
        config(['wms.test_tools' => true]);
        $project = $this->gift();
        $request = $this->send($project);

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->assertActionVisible('openLocationLink')
            ->assertActionHasUrl('openLocationLink', route('choose-location.show', $request->token));

        // Once answered, the link is closed and the button goes.
        $this->post(route('choose-location.store', $request->token), ['country_id' => $this->buildable()->id]);

        Livewire::test(ViewProject::class, ['record' => $project->refresh()->getRouteKey()])
            ->assertActionHidden('openLocationLink');
    }

    public function test_a_well_never_sent_an_email_has_no_test_link(): void
    {
        config(['wms.test_tools' => true]);
        $project = $this->gift();
        $this->actingAs($this->ops);

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->assertActionHidden('openLocationLink');
    }

    public function test_the_test_link_button_is_off_on_a_real_site(): void
    {
        config(['wms.test_tools' => false]);
        $project = $this->gift();
        $this->send($project);

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->assertActionHidden('openLocationLink');
    }

    public function test_the_email_has_a_button_and_nothing_about_the_donor(): void
    {
        $request = $this->send($this->gift());

        $html = (new ChooseLocationMail($request))->render();

        $this->assertStringContainsString(route('choose-location.show', $request->token), $html);
        $this->assertStringContainsString('Choose the location', $html);
        $this->assertStringNotContainsString('Amina', $html);
    }

    public function test_it_is_not_offered_once_the_well_has_a_country(): void
    {
        $project = $this->gift();
        $this->actingAs($this->ops);
        app(AssignCountry::class)->handle($project, $this->buildable());

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->assertActionHidden('assignCountry');
    }

    public function test_a_viewer_cannot_send_it(): void
    {
        $project = $this->gift();
        $this->actingAs(User::factory()->create(['role' => UserRole::Viewer]));

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->assertActionHidden('assignCountry');
    }

    public function test_the_location_is_chosen_and_the_well_is_placed(): void
    {
        $project = $this->gift();
        $request = $this->send($project);
        $country = $this->buildable();
        $region = Region::firstOrCreate(['country_id' => $country->id, 'name' => 'Test Province']);

        auth()->logout();

        $this->get(route('choose-location.show', $request->token))
            ->assertOk()
            ->assertSee('Where should this well be built?')
            ->assertSee($country->name)
            ->assertSee('Test Province')
            ->assertDontSee('Amina');

        $this->post(route('choose-location.store', $request->token), [
            'country_id' => $country->id,
            'region_id' => $region->id,
            'village' => 'Goth Ali',
            'latitude' => '25.3960',
            'longitude' => '68.3578',
        ])->assertOk()->assertSee('the location is saved')->assertSee('Goth Ali');

        $project->refresh();
        $this->assertInstanceOf(CountryAssigned::class, $project->status);
        $this->assertSame($country->id, $project->country_id);
        $this->assertSame($region->id, $project->region_id);
        $this->assertSame('Goth Ali', $project->village);
        $this->assertEqualsWithDelta(25.396, (float) $project->latitude, 0.0001);
        $this->assertEqualsWithDelta(68.3578, (float) $project->longitude, 0.0001);
        $this->assertSame(AssignCountry::BY_EMAIL, $project->country_assignment_method);
        $this->assertNotNull($request->refresh()->used_at);

        $this->assertDatabaseHas('project_status_histories', [
            'project_id' => $project->id,
            'note' => 'Chosen by office@example.test from the choose-location email.',
        ]);

        $this->assertTrue($this->ops->notifications()->where('data', 'like', '%Location chosen%')->exists());
    }

    public function test_a_province_not_on_file_can_be_typed(): void
    {
        $project = $this->gift();
        $request = $this->send($project);
        $country = $this->buildable();

        $this->post(route('choose-location.store', $request->token), [
            'country_id' => $country->id,
            'new_region' => 'New District',
        ])->assertOk();

        $this->assertSame('New District', $project->refresh()->region?->name);
        $this->assertSame($country->id, $project->region->country_id);
    }

    public function test_half_a_gps_point_is_refused(): void
    {
        $project = $this->gift();
        $request = $this->send($project);

        $this->from(route('choose-location.show', $request->token))
            ->post(route('choose-location.store', $request->token), [
                'country_id' => $this->buildable()->id,
                'latitude' => '25.39',
            ])->assertSessionHasErrors('longitude');

        $this->assertInstanceOf(DonationReceived::class, $project->refresh()->status);
    }

    public function test_a_partner_is_offered_only_its_own_countries(): void
    {
        $partner = $this->partner();
        $own = $partner->countries()->wherePivot('is_active', true)->pluck('countries.id');
        $elsewhere = Country::where('is_active', true)->whereNotIn('id', $own)
            ->whereHas('implementers', fn ($q) => $q->where('implementers.is_active', true))
            ->first()
            ?? Country::where('is_active', true)->whereNotIn('id', $own)->firstOrFail();

        $request = $this->send($this->gift(), 'field@partner.test', $partner);

        $this->assertEqualsCanonicalizing($request->countries()->pluck('id')->all(),
            Country::where('is_active', true)->whereIn('id', $own)->pluck('id')->all());

        $this->from(route('choose-location.show', $request->token))
            ->post(route('choose-location.store', $request->token), ['country_id' => $elsewhere->id])
            ->assertSessionHasErrors('country_id');
    }

    public function test_the_link_works_only_once(): void
    {
        $request = $this->send($this->gift());
        $country = $this->buildable();

        $this->post(route('choose-location.store', $request->token), ['country_id' => $country->id])->assertOk();

        $this->get(route('choose-location.show', $request->token))->assertOk()->assertSee('already saved');
        $this->post(route('choose-location.store', $request->token), ['country_id' => $country->id])
            ->assertOk()->assertSee('already saved');
    }

    public function test_an_expired_link_does_nothing(): void
    {
        $project = $this->gift();
        $request = $this->send($project);
        $this->travel(LocationRequest::VALID_DAYS + 1)->days();

        $this->get(route('choose-location.show', $request->token))->assertOk()->assertSee('expired');
        $this->post(route('choose-location.store', $request->token), ['country_id' => $this->buildable()->id])
            ->assertOk()->assertSee('expired');

        $this->assertInstanceOf(DonationReceived::class, $project->refresh()->status);
    }

    public function test_sending_again_closes_the_earlier_link(): void
    {
        $project = $this->gift();
        $old = $this->send($project, 'old@example.test');
        $new = $this->send($project, 'new@example.test');

        $this->get(route('choose-location.show', $old->token))->assertSee('expired');
        $this->get(route('choose-location.show', $new->token))->assertSee('Where should this well be built?');
    }

    public function test_the_link_closes_when_the_team_places_the_well_first(): void
    {
        $project = $this->gift();
        $request = $this->send($project);
        app(AssignCountry::class)->handle($project, $this->buildable());

        $this->get(route('choose-location.show', $request->token))->assertOk()->assertSee('already been chosen');
    }

    public function test_a_country_nobody_builds_in_is_refused(): void
    {
        $project = $this->gift();
        $request = $this->send($project);
        $nowhere = Country::create(['name' => 'Nowhere', 'iso_code' => 'NW', 'is_active' => true]);

        $this->get(route('choose-location.show', $request->token))->assertDontSee('Nowhere');

        $this->from(route('choose-location.show', $request->token))
            ->post(route('choose-location.store', $request->token), ['country_id' => $nowhere->id])
            ->assertRedirect(route('choose-location.show', $request->token))
            ->assertSessionHasErrors('country_id');

        $this->assertInstanceOf(DonationReceived::class, $project->refresh()->status);
    }

    public function test_an_unknown_link_is_not_found(): void
    {
        $this->get('/choose-location/not-a-real-token')->assertNotFound();
    }
}

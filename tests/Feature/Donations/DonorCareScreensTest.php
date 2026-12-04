<?php

declare(strict_types=1);

namespace Tests\Feature\Donations;

use App\Domain\Document\Models\ProjectDocument;
use App\Domain\Donation\Actions\SetDonorFollowUp;
use App\Domain\Donation\Exceptions\DonorCommunicationRefused;
use App\Domain\Donation\Models\CommunicationStatus;
use App\Domain\Donation\Models\Donation;
use App\Domain\Donation\Models\DonorCommunication;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Enums\UserRole;
use App\Filament\Resources\Donations\DonationResource;
use App\Filament\Resources\Donations\Pages\ListDonations;
use App\Filament\Resources\Donations\Pages\ViewDonation;
use App\Filament\Resources\Donations\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\Donations\Widgets\DonorCareRoleStrip;
use App\Mail\DonorUpdateMail;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The Donor Care screens as the client drew them (28 November 2026): the
 * list with Project Status and "No Action" (Screen 01), the donation page
 * with its summary, timeline, next follow-up and tabs (Screen 02), and the
 * formatted email (Screen 03).
 */
class DonorCareScreensTest extends TestCase
{
    use RefreshDatabase;

    private User $donorCare;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(ReferenceDataSeeder::class);

        $this->donorCare = User::factory()->create(['role' => UserRole::DonorCare]);
        $this->actingAs($this->donorCare);
    }

    private function donation(array $attributes = []): Donation
    {
        return Donation::create([
            'reference' => 'DON-2026-'.random_int(10000, 99999),
            'donor_name' => 'Amina Khan',
            'donor_email' => 'amina@example.test',
            'amount' => 4500,
            'currency' => 'USD',
            'received_at' => now(),
            ...$attributes,
        ]);
    }

    private function project(Donation $donation, string $status = 'construction'): Project
    {
        return Project::create([
            'project_id' => 'P-IH-WSH-2026-0'.random_int(1000, 9999),
            'donation_id' => $donation->getKey(),
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'country_id' => Country::where('iso_code', 'PK')->value('id'),
            'status' => $status,
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
        ]);
    }

    public function test_the_list_shows_project_status_and_no_action(): void
    {
        $quiet = $this->donation();
        $this->project($quiet);
        $sent = $this->donation(['communication_status' => CommunicationStatus::LocationUpdateSent]);
        $this->project($sent, 'inauguration');

        Livewire::test(ListDonations::class)
            ->assertTableColumnFormattedStateSet('communication_status', 'No Action', $quiet)
            ->assertTableColumnFormattedStateSet('communication_status', 'Location Update Sent', $sent)
            ->assertTableColumnStateSet('project_status', ['In Progress'], $quiet)
            ->assertTableColumnStateSet('project_status', ['Completed'], $sent)
            // "No Action" is a value to filter on too.
            ->filterTable('communication_status', ['none'])
            ->assertCanSeeTableRecords([$quiet])
            ->assertCanNotSeeTableRecords([$sent]);
    }

    public function test_the_role_strip_is_for_donor_care_only(): void
    {
        $this->get(DonationResource::getUrl('index'))->assertOk()->assertSeeLivewire(DonorCareRoleStrip::class);

        $this->actingAs(User::factory()->create(['role' => UserRole::Operations]));
        $this->get(DonationResource::getUrl('index'))->assertOk()->assertDontSeeLivewire(DonorCareRoleStrip::class);
    }

    public function test_the_donation_page_has_the_summary_timeline_and_tabs(): void
    {
        $donation = $this->donation();
        $project = $this->project($donation);
        $donation->communications()->create([
            'user_id' => $this->donorCare->getKey(),
            'kind' => DonorCommunication::KIND_NOTE,
            'status' => DonorCommunication::STATUS_SENT,
            'subject' => 'Donor inquiry',
            'body' => 'Asked for the location and the expected timeline.',
            'occurred_at' => now(),
        ]);

        $this->get(DonationResource::getUrl('view', ['record' => $donation]))
            ->assertOk()
            ->assertSeeInOrder(['Donation Details', $donation->reference, 'Project Status', 'Communication Status', 'No Action'])
            ->assertSee(['Donation Information', 'Donor Information', 'Communication &amp; Follow-Up', 'Next Follow-Up', 'No upcoming follow-up'], false)
            ->assertSee('Asked for the location and the expected timeline.')
            ->assertSee(['Linked Project (1)', $project->project_id])
            // The tabs, with their counts.
            ->assertSee(['Project', 'Communication', 'Documents']);
    }

    public function test_the_documents_tab_gathers_the_gifts_wells_documents(): void
    {
        $donation = $this->donation();
        $mine = ProjectDocument::create([
            'project_id' => $this->project($donation)->getKey(), 'title' => 'Final photo', 'type' => 'photo',
            'source' => ProjectDocument::SOURCE_LINK, 'url' => 'https://example.test/final',
        ]);
        $other = ProjectDocument::create([
            'project_id' => $this->project($this->donation())->getKey(), 'title' => 'Someone else', 'type' => 'photo',
            'source' => ProjectDocument::SOURCE_LINK, 'url' => 'https://example.test/other',
        ]);

        Livewire::test(DocumentsRelationManager::class, ['ownerRecord' => $donation, 'pageClass' => ViewDonation::class])
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$other]);
    }

    public function test_a_follow_up_is_set_shown_and_announced_on_the_day(): void
    {
        $donation = $this->donation();

        app(SetDonorFollowUp::class)->handle($donation, $this->donorCare, Carbon::parse('2026-12-10'), 'Ask about the dedication');

        $this->get(DonationResource::getUrl('view', ['record' => $donation]))
            ->assertSee(['10 Dec 2026', 'Ask about the dedication']);

        // The scheduler runs with nobody signed in; whoever is signed in is left out of a notice.
        $this->app['auth']->forgetGuards();
        $this->travelTo(Carbon::parse('2026-12-10 08:15'));
        $this->artisan('wms:due-alerts')->assertSuccessful();

        $notice = $this->donorCare->notifications()->sole();
        $this->assertSame("Donor follow-up today: {$donation->reference} (Amina Khan)", $notice->data['title']);
        $this->assertSame('Ask about the dedication', $notice->data['body']);

        // Clearing the date stops the reminders.
        app(SetDonorFollowUp::class)->handle($donation, $this->donorCare, null);
        $this->assertNull($donation->refresh()->next_follow_up_on);
        $this->assertNull($donation->next_follow_up_note);
    }

    public function test_finance_cannot_set_a_follow_up(): void
    {
        $this->expectException(DonorCommunicationRefused::class);

        app(SetDonorFollowUp::class)->handle($this->donation(), User::factory()->create(['role' => UserRole::Finance]), now()->addWeek());
    }

    public function test_the_email_goes_formatted_and_cleaned_with_a_text_copy(): void
    {
        $donation = $this->donation();
        $entry = $donation->communications()->create([
            'kind' => DonorCommunication::KIND_EMAIL_SENT,
            'status' => DonorCommunication::STATUS_SENT,
            'to_email' => 'amina@example.test',
            'subject' => 'Your well',
            'body' => '<p>Dear Amina,</p><p>Your well is <strong>ready</strong>.<script>alert(1)</script></p><ul><li>Photos attached</li></ul><p><a href="https://example.test" onclick="steal()">Album</a></p>',
            'occurred_at' => now(),
        ]);

        $mail = new DonorUpdateMail($entry);

        $mail->assertSeeInHtml('<strong>ready</strong>', false);
        $mail->assertDontSeeInHtml('<script', false);
        $mail->assertDontSeeInHtml('onclick', false);
        $mail->assertSeeInText('Your well is ready.');
        $mail->assertSeeInText('- Photos attached');
        $mail->assertDontSeeInText('<strong>');
    }

    public function test_an_older_plain_text_email_keeps_its_lines(): void
    {
        $entry = $this->donation()->communications()->create([
            'kind' => DonorCommunication::KIND_EMAIL_SENT,
            'status' => DonorCommunication::STATUS_SENT,
            'subject' => 'Hello',
            'body' => "Dear Amina,\n\nLine one\nLine two & more",
            'occurred_at' => now(),
        ]);

        $mail = new DonorUpdateMail($entry);

        $mail->assertSeeInHtml('<p>Dear Amina,</p><p>Line one<br>', false);
        $mail->assertSeeInHtml('Line two &amp; more</p>', false);
        $mail->assertSeeInText("Line one\nLine two & more", false);
    }
}

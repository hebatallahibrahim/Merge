<?php

declare(strict_types=1);

namespace Tests\Feature\Donations;

use App\Domain\Document\Models\ProjectDocument;
use App\Domain\Donation\Actions\SendDonorEmail;
use App\Domain\Donation\Exceptions\DonorCommunicationRefused;
use App\Domain\Donation\Models\CommunicationStatus;
use App\Domain\Donation\Models\Donation;
use App\Domain\Donation\Models\DonorCommunication;
use App\Domain\Donation\Support\DonorEmailTemplates;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Enums\UserRole;
use App\Filament\Resources\Donations\DonationResource;
use App\Filament\Resources\Donations\Pages\ListDonations;
use App\Filament\Resources\Donations\Pages\SendDonationEmail;
use App\Filament\Resources\Donations\Pages\ViewDonation;
use App\Filament\Resources\Donations\RelationManagers\CommunicationsRelationManager;
use App\Mail\DonorUpdateMail;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

/**
 * The client's Donor Care workflow (28 November 2026): the communication
 * status on the donations list, the donor page with its history and
 * projects, and Send Email with its three templates.
 */
class DonorCareTest extends TestCase
{
    use RefreshDatabase;

    private User $donorCare;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(ReferenceDataSeeder::class);
        Mail::fake();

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

    private function project(Donation $donation, array $attributes = []): Project
    {
        return Project::create([
            'project_id' => 'P-IH-WSH-2026-0'.random_int(1000, 9999),
            'donation_id' => $donation->getKey(),
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'country_id' => Country::where('iso_code', 'PK')->value('id'),
            'village' => 'Chak 42',
            'status' => 'construction',
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
            ...$attributes,
        ]);
    }

    public function test_the_location_template_names_the_well_and_where_it_is(): void
    {
        $donation = $this->donation();
        $project = $this->project($donation);

        $body = DonorEmailTemplates::body(DonorEmailTemplates::LOCATION_UPDATE, $donation, $project);

        $this->assertStringContainsString('Dear Amina Khan', $body);
        $this->assertStringContainsString($project->project_id, $body);
        $this->assertStringContainsString('Chak 42', $body);
        $this->assertStringContainsString('Pakistan', $body);
        $this->assertSame("Your well {$project->project_id} has a location", DonorEmailTemplates::subject(DonorEmailTemplates::LOCATION_UPDATE, $donation, $project));
    }

    public function test_choosing_a_template_fills_the_subject_and_message(): void
    {
        $donation = $this->donation();
        $project = $this->project($donation);

        $page = Livewire::test(SendDonationEmail::class, ['record' => $donation->getKey()])
            // One well: the email is about it without being asked.
            ->assertSchemaStateSet(['to_email' => 'amina@example.test', 'project_id' => $project->getKey()])
            ->fillForm(['template' => DonorEmailTemplates::COMPLETION_UPDATE])
            ->assertSchemaStateSet(['subject' => "Your well {$project->project_id} is complete"]);

        // The template's plain text goes into the editor as paragraphs.
        $this->assertStringStartsWith('<p>Dear Amina Khan,</p>', $page->instance()->form->getState()['body']);
    }

    public function test_sending_the_location_update_emails_the_donor_and_records_it(): void
    {
        $donation = $this->donation();
        $project = $this->project($donation);

        Livewire::test(ViewDonation::class, ['record' => $donation->getKey()])
            ->assertActionVisible('sendEmail')
            ->assertActionHasUrl('sendEmail', DonationResource::getUrl('email', ['record' => $donation]));

        Livewire::test(SendDonationEmail::class, ['record' => $donation->getKey()])
            ->fillForm([
                'to_email' => 'amina@example.test',
                'project_id' => $project->getKey(),
                'template' => DonorEmailTemplates::LOCATION_UPDATE,
            ])
            ->fillForm([
                'subject' => 'Your well has a location',
                'body' => '<p>Dear Amina, your well is in <strong>Chak 42</strong>.</p>',
            ])
            ->callAction('send')
            ->assertHasNoFormErrors()
            ->assertRedirect(DonationResource::getUrl('view', ['record' => $donation]));

        Mail::assertSent(DonorUpdateMail::class, fn (DonorUpdateMail $mail): bool => $mail->hasTo('amina@example.test')
            && $mail->communication->subject === 'Your well has a location');

        $entry = DonorCommunication::sole();
        $this->assertSame(DonorCommunication::STATUS_SENT, $entry->status);
        $this->assertSame($project->getKey(), (int) $entry->project_id);
        $this->assertSame($this->donorCare->getKey(), (int) $entry->user_id);
        $this->assertSame(CommunicationStatus::LocationUpdateSent, $donation->refresh()->communication_status);
    }

    public function test_a_draft_is_kept_unsent_and_can_be_finished_from_the_history(): void
    {
        $donation = $this->donation();

        Livewire::test(SendDonationEmail::class, ['record' => $donation->getKey()])
            ->fillForm(['to_email' => 'amina@example.test', 'template' => DonorEmailTemplates::CLARIFICATION])
            ->fillForm(['subject' => 'A question', 'body' => '<p>Which village did you have in mind?</p>'])
            ->callAction('saveDraft')
            ->assertHasNoFormErrors();

        Mail::assertNothingSent();
        $draft = DonorCommunication::sole();
        $this->assertTrue($draft->isDraft());
        $this->assertNull($donation->refresh()->communication_status);

        // Continue opens the draft on the Send Email page, to be finished there.
        Livewire::test(CommunicationsRelationManager::class, ['ownerRecord' => $donation, 'pageClass' => ViewDonation::class])
            ->assertCanSeeTableRecords([$draft])
            ->assertActionHasUrl(TestAction::make('continueDraft')->table($draft), DonationResource::getUrl('email', ['record' => $donation, 'draft' => $draft->getKey()]));

        Livewire::withQueryParams(['draft' => $draft->getKey()])
            ->test(SendDonationEmail::class, ['record' => $donation->getKey()])
            ->assertSchemaStateSet(['subject' => 'A question', 'to_email' => 'amina@example.test'])
            ->fillForm(['body' => '<p>Which village, please?</p>'])
            ->callAction('send')
            ->assertHasNoFormErrors();

        Mail::assertSent(DonorUpdateMail::class, 1);
        $this->assertSame(1, DonorCommunication::count());
        $this->assertSame(DonorCommunication::STATUS_SENT, $draft->refresh()->status);
        $this->assertSame('<p>Which village, please?</p>', $draft->body);
        $this->assertSame(CommunicationStatus::FollowUpNeeded, $donation->refresh()->communication_status);
    }

    public function test_project_documents_go_with_the_email(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('project-documents/final.jpg', 'photo');

        $donation = $this->donation();
        $project = $this->project($donation);
        $photo = ProjectDocument::create([
            'project_id' => $project->getKey(), 'title' => 'Final photo', 'type' => 'photo',
            'source' => ProjectDocument::SOURCE_UPLOAD, 'file_path' => 'project-documents/final.jpg',
        ]);
        $link = ProjectDocument::create([
            'project_id' => $project->getKey(), 'title' => 'Handover album', 'type' => 'photo',
            'source' => ProjectDocument::SOURCE_LINK, 'url' => 'https://example.test/album',
        ]);

        $entry = app(SendDonorEmail::class)->handle($donation, $this->donorCare, [
            'to_email' => 'amina@example.test', 'project_id' => $project->getKey(),
            'template' => DonorEmailTemplates::COMPLETION_UPDATE, 'subject' => 'Complete', 'body' => 'Done.',
            'document_ids' => [$photo->getKey(), $link->getKey()],
        ]);

        $this->assertEqualsCanonicalizing(['Final photo.jpg', 'Handover album'], collect($entry->attachments)->pluck('name')->all());

        $mail = new DonorUpdateMail($entry);
        $this->assertCount(1, $mail->attachments());
        $mail->assertSeeInText('Handover album: https://example.test/album');
        $this->assertSame(CommunicationStatus::CompletionSent, $donation->refresh()->communication_status);
    }

    public function test_another_gifts_project_or_document_is_refused(): void
    {
        $donation = $this->donation();
        $other = $this->project($this->donation());

        $this->expectException(DonorCommunicationRefused::class);

        app(SendDonorEmail::class)->handle($donation, $this->donorCare, [
            'to_email' => 'amina@example.test', 'project_id' => $other->getKey(), 'subject' => 'x', 'body' => 'x',
        ]);
    }

    public function test_a_mail_server_refusal_records_nothing(): void
    {
        $donation = $this->donation();
        Mail::shouldReceive('to')->andThrow(new TransportException('Connection refused'));

        Livewire::test(SendDonationEmail::class, ['record' => $donation->getKey()])
            ->fillForm(['to_email' => 'amina@example.test', 'template' => DonorEmailTemplates::CLARIFICATION])
            ->fillForm(['subject' => 'A question', 'body' => '<p>Hello</p>'])
            ->callAction('send')
            ->assertNotified('The email could not be sent')
            ->assertNoRedirect();

        $this->assertSame(0, DonorCommunication::count());
        $this->assertNull($donation->refresh()->communication_status);
    }

    public function test_a_note_is_added_and_can_mark_a_follow_up(): void
    {
        $donation = $this->donation();

        Livewire::test(ViewDonation::class, ['record' => $donation->getKey()])
            ->callAction('addNote', [
                'kind' => DonorCommunication::KIND_PHONE_CALL,
                'body' => 'Operations needs the donor\'s preferred village.',
                'communication_status' => CommunicationStatus::FollowUpNeeded->value,
                'occurred_at' => now()->toDateTimeString(),
            ])
            ->assertHasNoActionErrors();

        $note = DonorCommunication::sole();
        $this->assertSame(DonorCommunication::KIND_PHONE_CALL, $note->kind);
        $this->assertSame('Phone call', $note->kindLabel());
        $this->assertSame(CommunicationStatus::FollowUpNeeded, $donation->refresh()->communication_status);
    }

    public function test_finance_and_viewers_read_the_history_but_do_not_write_to_donors(): void
    {
        $donation = $this->donation();

        foreach ([UserRole::Finance, UserRole::Viewer, UserRole::Engineering] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user);

            Livewire::test(ViewDonation::class, ['record' => $donation->getKey()])
                ->assertActionHidden('sendEmail')
                ->assertActionHidden('addNote');

            $this->assertFalse(SendDonorEmail::mayCommunicate($user), $role->value);
        }

        $this->expectException(DonorCommunicationRefused::class);
        app(SendDonorEmail::class)->handle($donation, $user, ['to_email' => 'a@example.test', 'subject' => 'x', 'body' => 'x']);
    }

    public function test_operations_writes_to_donors_too(): void
    {
        $this->assertTrue(SendDonorEmail::mayCommunicate(User::factory()->create(['role' => UserRole::Operations])));
    }

    public function test_the_list_filters_by_communication_and_project_and_searches_items(): void
    {
        $sent = $this->donation(['communication_status' => CommunicationStatus::LocationUpdateSent]);
        $chasing = $this->donation(['communication_status' => CommunicationStatus::FollowUpNeeded]);
        $this->project($sent, ['status' => 'drilling']);
        $this->project($chasing);

        Livewire::test(ListDonations::class)
            ->filterTable('communication_status', [CommunicationStatus::FollowUpNeeded->value])
            ->assertCanSeeTableRecords([$chasing])
            ->assertCanNotSeeTableRecords([$sent])
            ->resetTableFilters()
            ->filterTable('project_stage', ['drilling'])
            ->assertCanSeeTableRecords([$sent])
            ->assertCanNotSeeTableRecords([$chasing]);
    }

    public function test_the_donor_page_shows_the_same_donors_other_gifts(): void
    {
        $first = $this->donation(['virtuous_contact_id' => 501]);
        $second = $this->donation(['virtuous_contact_id' => 501, 'donor_email' => null]);
        $stranger = $this->donation(['donor_email' => 'someone@example.test']);

        $this->assertSame([$second->getKey()], $first->relatedDonations()->modelKeys());
        $this->assertSame([], $stranger->relatedDonations()->modelKeys());

        $this->get(DonationResource::getUrl('view', ['record' => $first]))
            ->assertOk()
            ->assertSee($second->reference)
            ->assertSee('Send Email')
            ->assertSee('Add Communication Note');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Donations;

use App\Domain\Donation\Actions\SendDonorEmail;
use App\Domain\Donation\Models\CommunicationStatus;
use App\Domain\Donation\Models\Donation;
use App\Domain\Donation\Models\DonorCommunication;
use App\Domain\Donation\Support\DonorEmailTemplates;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Enums\UserRole;
use App\Filament\Resources\Donations\Pages\ListDonations;
use App\Filament\Resources\Donations\Pages\ViewDonation;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Mail\DonorMessageMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Donor Care's and Finance's workflows (client documents, 28 November
 * 2026): email the donor from the gift, keep the history, track where
 * Donor Care stands, and let Finance read gifts without changing them.
 */
class DonorCareTest extends TestCase
{
    use RefreshDatabase;

    private Donation $donation;

    private Project $well;

    protected function setUp(): void
    {
        parent::setUp();

        $this->donation = Donation::create([
            'reference' => 'DON-2026-00077', 'donor_name' => 'Amina Yusuf',
            'quantity' => 1, 'amount' => 4559.42, 'currency' => 'USD', 'received_at' => '2026-11-11 10:00:00',
            'dedication' => 'For my mother',
        ]);

        $country = Country::create(['name' => 'Pakistan', 'iso_code' => 'PK', 'is_active' => true]);

        $this->well = Project::create([
            'project_id' => 'P-IH-WSH-2026-00077',
            'donation_id' => $this->donation->id,
            'status' => 'country_assigned',
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
            'country_id' => $country->id,
            'village' => 'Islamkot',
        ]);
    }

    private function user(UserRole $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    public function test_donor_care_emails_the_donor_and_it_is_kept_in_the_history(): void
    {
        Mail::fake();
        $this->actingAs($this->user(UserRole::DonorCare));

        Livewire::test(ViewDonation::class, ['record' => $this->donation->getRouteKey()])
            ->callAction('sendDonorEmail', data: [
                'project_id' => $this->well->id,
                'template' => DonorEmailTemplates::LOCATION,
                'to' => 'amina@example.test',
                'subject' => 'Your well P-IH-WSH-2026-00077 has a location',
                'body' => 'Dear Amina Yusuf, your well is in Islamkot, Pakistan.',
            ])
            ->assertHasNoActionErrors();

        Mail::assertSent(DonorMessageMail::class, fn (DonorMessageMail $mail): bool => $mail->hasTo('amina@example.test')
            && $mail->subjectLine === 'Your well P-IH-WSH-2026-00077 has a location');

        $entry = DonorCommunication::sole();
        $this->assertSame(DonorCommunication::EMAIL_SENT, $entry->kind);
        $this->assertSame($this->well->id, $entry->project_id);
        $this->assertSame('amina@example.test', $entry->recipient);

        $this->donation->refresh();
        $this->assertSame(CommunicationStatus::LocationUpdateSent, $this->donation->communication_status);
        // The address is kept for next time; the received date is untouched.
        $this->assertSame('amina@example.test', $this->donation->donor_email);
        $this->assertSame('2026-11-11 10:00:00', $this->donation->received_at->format('Y-m-d H:i:s'));
    }

    public function test_the_templates_draft_from_the_gift_and_its_well(): void
    {
        $location = DonorEmailTemplates::draft(DonorEmailTemplates::LOCATION, $this->donation, $this->well);
        $this->assertSame('Your well P-IH-WSH-2026-00077 has a location', $location['subject']);
        $this->assertStringContainsString('Dear Amina Yusuf', $location['body']);
        $this->assertStringContainsString('Islamkot, Pakistan', $location['body']);

        $completion = DonorEmailTemplates::draft(DonorEmailTemplates::COMPLETION, $this->donation, $this->well);
        $this->assertStringContainsString('For my mother', $completion['body']);

        $question = DonorEmailTemplates::draft(DonorEmailTemplates::CLARIFICATION, $this->donation, null);
        $this->assertStringContainsString('DON-2026-00077', $question['subject']);

        $this->assertSame(CommunicationStatus::CompletionSent, DonorEmailTemplates::statusAfter(DonorEmailTemplates::COMPLETION));
        $this->assertSame(CommunicationStatus::FollowUpNeeded, DonorEmailTemplates::statusAfter(DonorEmailTemplates::CLARIFICATION));
    }

    public function test_nothing_is_recorded_when_the_address_is_wrong(): void
    {
        Mail::fake();

        try {
            app(SendDonorEmail::class)->handle($this->donation, $this->user(UserRole::DonorCare), [
                'to' => 'not-an-address', 'subject' => 'Hello', 'body' => 'Hello',
            ]);
            $this->fail('A bad address was accepted.');
        } catch (InvalidArgumentException) {
        }

        Mail::assertNothingSent();
        $this->assertSame(0, DonorCommunication::count());
    }

    public function test_a_note_goes_into_the_history_and_can_flag_a_follow_up(): void
    {
        $this->actingAs($this->user(UserRole::Operations));

        Livewire::test(ViewDonation::class, ['record' => $this->donation->getRouteKey()])
            ->callAction('addDonorNote', data: [
                'kind' => DonorCommunication::NOTE,
                'body' => 'Operations need the dedication spelt out.',
                'occurred_at' => now()->subHour(),
                'communication_status' => CommunicationStatus::FollowUpNeeded->value,
            ])
            ->assertHasNoActionErrors();

        $this->assertSame('Operations need the dedication spelt out.', DonorCommunication::sole()->body);
        $this->assertSame(CommunicationStatus::FollowUpNeeded, $this->donation->refresh()->communication_status);
    }

    public function test_the_list_filters_by_communication_and_project_status(): void
    {
        $other = Donation::create([
            'reference' => 'DON-2026-00078', 'donor_name' => 'Bilal Khan',
            'quantity' => 1, 'amount' => 100, 'currency' => 'USD', 'received_at' => now(),
            'communication_status' => CommunicationStatus::CompletionSent,
        ]);

        $this->actingAs($this->user(UserRole::DonorCare));

        Livewire::test(ListDonations::class)
            ->filterTable('communication_status', CommunicationStatus::CompletionSent->value)
            ->assertCanSeeTableRecords([$other])
            ->assertCanNotSeeTableRecords([$this->donation])
            ->resetTableFilters()
            ->filterTable('communication_status', 'none')
            ->assertCanSeeTableRecords([$this->donation])
            ->assertCanNotSeeTableRecords([$other])
            ->resetTableFilters()
            ->filterTable('project_status', 'country_assigned')
            ->assertCanSeeTableRecords([$this->donation])
            ->assertCanNotSeeTableRecords([$other])
            ->resetTableFilters()
            ->searchTable('Bilal')
            ->assertCanSeeTableRecords([$other])
            ->assertCanNotSeeTableRecords([$this->donation]);
    }

    public function test_finance_reads_the_gift_but_does_not_write_to_the_donor_or_edit_it(): void
    {
        $this->actingAs($this->user(UserRole::Finance));

        Livewire::test(ViewDonation::class, ['record' => $this->donation->getRouteKey()])
            ->assertOk()
            ->assertSee('Amina Yusuf')
            ->assertActionHidden('sendDonorEmail')
            ->assertActionHidden('addDonorNote')
            ->assertActionHidden('editDonorContact')
            ->assertActionHidden('edit');
    }

    public function test_finance_sees_the_wells_money_on_the_project_page(): void
    {
        $finance = $this->user(UserRole::Finance);
        $this->well->update([
            'approved_budget' => 5000, 'admin_fee' => 250, 'donor_restriction' => 'Hand pump only',
            'budget_approved_by' => $finance->id, 'budget_approved_at' => now(),
        ]);

        $this->actingAs($finance);

        Livewire::test(ViewProject::class, ['record' => $this->well->getRouteKey()])
            ->assertOk()
            ->assertSee('Approved budget')
            ->assertSee('$5,000.00')
            ->assertSee('Hand pump only')
            ->assertSee('Set by Finance with Financial details.');
    }
}

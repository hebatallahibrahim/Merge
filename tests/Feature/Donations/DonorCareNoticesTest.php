<?php

declare(strict_types=1);

namespace Tests\Feature\Donations;

use App\Domain\Donation\Actions\AskDonorCare;
use App\Domain\Donation\Exceptions\DonorCommunicationRefused;
use App\Domain\Donation\Models\CommunicationStatus;
use App\Domain\Donation\Models\Donation;
use App\Domain\Donation\Models\DonorCommunication;
use App\Domain\Project\Actions\AdvanceProjectStage;
use App\Domain\Project\Actions\AssignCountry;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Domain\Project\States\Inauguration;
use App\Enums\UserRole;
use App\Filament\Resources\Donations\Pages\ViewDonation;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The three moments Donor Care is told to write to the donor (the
 * client's Donor Care workflow diagram, 28 November 2026): Operations asks
 * for a clarification (4A), the well gets a location (4B), and the well is
 * completed (4C).
 */
class DonorCareNoticesTest extends TestCase
{
    use RefreshDatabase;

    private User $operations;

    private User $donorCare;

    private User $finance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class, StageDeliverableSeeder::class]);

        $this->operations = User::factory()->create(['role' => UserRole::Operations]);
        $this->donorCare = User::factory()->create(['role' => UserRole::DonorCare]);
        $this->finance = User::factory()->create(['role' => UserRole::Finance]);
        $this->actingAs($this->operations);
    }

    private function donation(): Donation
    {
        return Donation::create([
            'reference' => 'DON-2026-'.random_int(10000, 99999),
            'donor_name' => 'Amina Khan',
            'donor_email' => 'amina@example.test',
            'amount' => 4500,
            'currency' => 'USD',
            'received_at' => now(),
        ]);
    }

    private function project(?Donation $donation, string $status = 'donation_received'): Project
    {
        return Project::create([
            'project_id' => 'P-IH-WSH-2026-0'.random_int(1000, 9999),
            'donation_id' => $donation?->getKey(),
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'country_id' => $status === 'donation_received' ? null : Country::where('iso_code', 'PK')->value('id'),
            'status' => $status,
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
        ]);
    }

    /** @return list<string> */
    private function titles(User $user): array
    {
        return $user->notifications()->get()->map(fn ($n): string => $n->data['title'])->all();
    }

    public function test_donor_care_is_told_to_send_the_location_email(): void
    {
        $project = $this->project($this->donation());

        app(AssignCountry::class)->handle($project, Country::where('iso_code', 'PK')->firstOrFail(), village: 'Chak 42');

        $notice = $this->donorCare->notifications()->sole();
        $this->assertSame("Tell the donor: location assigned for {$project->project_id}", $notice->data['title']);
        $this->assertStringContainsString('Chak 42', $notice->data['body']);
        $this->assertStringContainsString('Location Update email to Amina Khan', $notice->data['body']);
        $this->assertStringContainsString('/admin/donations/', $notice->data['actions'][0]['url']);

        // The stage notice itself still goes to the rest of the team only.
        $this->assertSame([], $this->titles($this->finance));
    }

    public function test_donor_care_is_told_to_send_the_completion_email(): void
    {
        $project = $this->project($this->donation(), 'construction');

        app(AdvanceProjectStage::class)->handle($project, Inauguration::class);

        $this->assertSame(["Tell the donor: {$project->project_id} is completed"], $this->titles($this->donorCare));
    }

    public function test_a_well_with_no_gift_tells_donor_care_nothing(): void
    {
        $project = $this->project(null);

        app(AssignCountry::class)->handle($project, Country::where('iso_code', 'PK')->firstOrFail());

        $this->assertSame([], $this->titles($this->donorCare));
    }

    public function test_operations_asks_donor_care_for_a_clarification(): void
    {
        $donation = $this->donation();
        $project = $this->project($donation);

        Livewire::test(ViewDonation::class, ['record' => $donation->getKey()])
            ->callAction('askDonorCare', data: [
                'project_id' => $project->getKey(),
                'question' => 'Is the dedication for her father or her grandfather?',
            ])
            ->assertHasNoActionErrors();

        $entry = $donation->communications()->sole();
        $this->assertSame(DonorCommunication::KIND_CLARIFICATION_REQUEST, $entry->kind);
        $this->assertSame('Asked by Operations', $entry->kindLabel());
        $this->assertSame($project->getKey(), (int) $entry->project_id);
        $this->assertSame(CommunicationStatus::FollowUpNeeded, $donation->refresh()->communication_status);

        $notice = $this->donorCare->notifications()->sole();
        $this->assertSame("Clarification needed: {$donation->reference} (Amina Khan)", $notice->data['title']);
        $this->assertStringContainsString('her father or her grandfather', $notice->data['body']);
        $this->assertStringContainsString($project->project_id, $notice->data['body']);
    }

    public function test_only_those_who_run_projects_can_ask(): void
    {
        $donation = $this->donation();

        $this->actingAs($this->donorCare);
        Livewire::test(ViewDonation::class, ['record' => $donation->getKey()])
            ->assertActionHidden('askDonorCare');

        $this->expectException(DonorCommunicationRefused::class);
        app(AskDonorCare::class)->handle($donation, $this->finance, 'Which village?');
    }
}

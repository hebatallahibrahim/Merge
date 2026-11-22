<?php

declare(strict_types=1);

namespace Tests\Feature\Donations;

use App\Domain\Donation\Models\Donation;
use App\Domain\Donation\Support\DonationForm;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Sponsorship\Models\SponsorshipItem;
use App\Enums\UserRole;
use App\Filament\Resources\Donations\Pages\ListDonations;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\SponsorshipItemSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The client's request of 10 November 2026: the test donation asks what
 * the real forms on baitulmaal.org/donate ask, for both the sponsored
 * water items and the general gift to the Water Access fund.
 */
class TestDonationFormTest extends TestCase
{
    use RefreshDatabase;

    private const ASIA = 'Sponsor a Water Project in Asia';

    private const AFRICA = 'Sponsor a Water Project in Africa';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['wms.test_tools' => true]);
        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class, SponsorshipItemSeeder::class]);
        $this->actingAs(User::factory()->create(['role' => UserRole::Operations]));
    }

    private function item(string $name): SponsorshipItem
    {
        return SponsorshipItem::where('external_name', $name)->firstOrFail();
    }

    public function test_every_item_on_the_form_is_in_the_catalogue(): void
    {
        $seeded = SponsorshipItem::pluck('external_name')->all();

        $this->assertSame([], array_values(array_diff(DonationForm::allItems(), $seeded)));
        $this->assertContains(DonationForm::WATER_FUND, $seeded);
        $this->assertCount(21, DonationForm::allItems());
    }

    public function test_a_sponsored_well_opens_its_projects_at_the_forms_price(): void
    {
        Livewire::test(ListDonations::class)
            ->callAction('testDonation', data: [
                'form' => DonationForm::WATER,
                'group' => self::ASIA,
                'item' => $this->item('Hand Pump Well (Sindh - Pakistan)')->id,
                'quantity' => 2,
                'donor' => 'Water Form',
                'currency' => 'USD',
                'placed' => 'no',
            ])
            ->assertHasNoActionErrors();

        $donation = Donation::sole();
        $this->assertEquals(580.00, (float) $donation->amount);
        $this->assertSame('USD', $donation->currency);
        $this->assertFalse((bool) $donation->is_recurring);

        // "No country chosen" was ticked, so both wait for a location.
        $this->assertSame(2, Project::where('donation_id', $donation->id)->whereNull('country_id')->count());
    }

    public function test_no_country_chosen_leaves_the_well_waiting_even_for_a_one_country_item(): void
    {
        Livewire::test(ListDonations::class)
            ->callAction('testDonation', data: [
                'form' => DonationForm::WATER,
                'group' => self::ASIA,
                'item' => $this->item('Hand Pump Well (Sindh - Pakistan)')->id,
                'quantity' => 1,
                'donor' => 'No Country',
                'currency' => 'USD',
                'placed' => 'no',
            ])
            ->assertHasNoActionErrors();

        $project = Project::sole();
        $this->assertNull($project->country_id);
        $this->assertSame('donation_received', $project->status->getValue());
    }

    public function test_a_chosen_country_places_the_well(): void
    {
        $pakistan = Country::where('iso_code', 'PK')->firstOrFail();

        Livewire::test(ListDonations::class)
            ->callAction('testDonation', data: [
                'form' => DonationForm::WATER,
                'group' => self::ASIA,
                'item' => $this->item('Hand Pump Well (Sindh - Pakistan)')->id,
                'quantity' => 1,
                'donor' => 'Chose Pakistan',
                'currency' => 'USD',
                'placed' => 'yes',
                'country_id' => $pakistan->id,
            ])
            ->assertHasNoActionErrors();

        $project = Project::sole();
        $this->assertSame($pakistan->id, $project->country_id);
        $this->assertSame('country_assigned', $project->status->getValue());
    }

    public function test_the_item_list_follows_the_chosen_group(): void
    {
        $sindh = $this->item('Hand Pump Well (Sindh - Pakistan)');

        Livewire::test(ListDonations::class)
            ->mountAction('testDonation')
            ->setActionData(['group' => self::AFRICA, 'item' => $sindh->id, 'donor' => 'Wrong group'])
            ->callMountedAction()
            ->assertHasActionErrors(['item']);

        $this->assertSame(0, Donation::count());
    }

    public function test_changing_the_group_clears_the_item(): void
    {
        Livewire::test(ListDonations::class)
            ->mountAction('testDonation')
            ->setActionData(['group' => self::ASIA, 'item' => $this->item('Solar Well (KPK - Pakistan)')->id])
            ->setActionData(['group' => self::AFRICA])
            ->assertActionDataSet(['item' => null]);
    }

    public function test_a_water_truck_is_recorded_without_opening_a_well(): void
    {
        Livewire::test(ListDonations::class)
            ->callAction('testDonation', data: [
                'form' => DonationForm::WATER,
                'group' => self::AFRICA,
                'item' => $this->item('Water Truck Refill (Sudan)')->id,
                'quantity' => 1,
                'donor' => 'Truck',
                'currency' => 'USD',
                'placed' => 'no',
            ])
            ->assertHasNoActionErrors();

        $this->assertEquals(175.00, (float) Donation::sole()->amount);
        $this->assertSame(0, Project::count());
    }

    public function test_a_general_water_gift_repeats_monthly_and_opens_no_well(): void
    {
        Livewire::test(ListDonations::class)
            ->callAction('testDonation', data: [
                'form' => DonationForm::CAUSE,
                'frequency' => 'monthly',
                'cause_amount' => '50',
                'currency' => 'GBP',
                'donor' => 'General',
            ])
            ->assertHasNoActionErrors();

        $donation = Donation::sole();
        $this->assertSame($this->item(DonationForm::WATER_FUND)->id, $donation->sponsorship_item_id);
        $this->assertEquals(50.00, (float) $donation->amount);
        $this->assertSame('GBP', $donation->currency);
        $this->assertTrue((bool) $donation->is_recurring);
        $this->assertSame(1, $donation->quantity);
        $this->assertSame(0, Project::count());
    }

    public function test_a_general_water_gift_can_be_any_amount(): void
    {
        Livewire::test(ListDonations::class)
            ->callAction('testDonation', data: [
                'form' => DonationForm::CAUSE,
                'frequency' => 'once',
                'cause_amount' => 'other',
                'other_amount' => '37.50',
                'currency' => 'USD',
                'donor' => 'Other',
            ])
            ->assertHasNoActionErrors();

        $this->assertEquals(37.50, (float) Donation::sole()->amount);
        $this->assertFalse((bool) Donation::sole()->is_recurring);
    }

    public function test_create_projects_is_only_offered_for_gifts_that_open_wells(): void
    {
        $gift = fn (string $item): Donation => Donation::create([
            'reference' => 'DON-T-'.uniqid(), 'sponsorship_item_id' => $this->item($item)->id,
            'quantity' => 1, 'amount' => 100, 'currency' => 'USD', 'received_at' => now(),
        ]);

        $general = $gift(DonationForm::WATER_FUND);
        $truck = $gift('Water Truck Refill (Sudan)');
        $well = $gift('Borehole Well (Yemen)');

        Livewire::test(ListDonations::class)
            ->assertTableActionHidden('createProjects', $general)
            ->assertTableActionHidden('createProjects', $truck)
            ->assertTableActionVisible('createProjects', $well)
            ->filterTable('not_split')
            ->assertCanNotSeeTableRecords([$general, $truck])
            ->assertCanSeeTableRecords([$well]);
    }

    public function test_the_recurring_filter_shows_only_recurring_gifts(): void
    {
        $gift = fn (bool $recurring): Donation => Donation::create([
            'reference' => 'DON-T-'.uniqid(), 'is_recurring' => $recurring,
            'quantity' => 1, 'amount' => 100, 'currency' => 'USD', 'received_at' => now(),
        ]);

        $monthly = $gift(true);
        $once = $gift(false);

        Livewire::test(ListDonations::class)
            ->filterTable('recurring')
            ->assertCanSeeTableRecords([$monthly])
            ->assertCanNotSeeTableRecords([$once]);
    }

    public function test_other_amount_is_required_when_chosen(): void
    {
        Livewire::test(ListDonations::class)
            ->callAction('testDonation', data: [
                'form' => DonationForm::CAUSE,
                'frequency' => 'once',
                'cause_amount' => 'other',
                'currency' => 'USD',
                'donor' => 'Missing',
            ])
            ->assertHasActionErrors(['other_amount']);

        $this->assertSame(0, Donation::count());
    }
}

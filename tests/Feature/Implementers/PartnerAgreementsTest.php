<?php

declare(strict_types=1);

namespace Tests\Feature\Implementers;

use App\Domain\Implementer\Actions\WarnOfExpiringAgreements;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Implementer\Models\ImplementerAgreement;
use App\Domain\Implementer\Models\ImplementerPrice;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\WellType;
use App\Enums\UserRole;
use App\Filament\Resources\Implementers\Pages\CreateImplementer;
use App\Filament\Resources\Implementers\Pages\EditImplementer;
use App\Filament\Resources\Implementers\RelationManagers\PricesRelationManager;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Partners and agreements carry codes (PRT-PAK-001, AGR-PAK-001-2026-01),
 * rates sit under an agreement and run for its term, and the team hears
 * two months before an agreement ends.
 */
class PartnerAgreementsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-05 09:00:00');
        $this->withoutVite();
        $this->seed(ReferenceDataSeeder::class);
        $this->actingAs(User::factory()->create(['role' => UserRole::Administrator]));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function hin(): Implementer
    {
        return Implementer::where('name', 'Help In Need')->firstOrFail();
    }

    private function pakistan(): Country
    {
        return Country::where('iso_code', 'PK')->firstOrFail();
    }

    public function test_seeded_partners_have_codes_and_the_mou_is_one_agreement(): void
    {
        $hin = $this->hin();

        $this->assertSame('PRT-PAK-001', $hin->code);
        $this->assertSame(1, $hin->agreements()->count(), 'The four MoU rates should share one agreement.');

        $agreement = $hin->agreements()->sole();
        $this->assertSame('AGR-PAK-001-2026-01', $agreement->code);
        $this->assertSame('MoU HIN-PAK Water Access 2026', $agreement->title);
        $this->assertSame(4, $agreement->prices()->count());
    }

    public function test_a_new_partner_gets_the_next_code_for_its_country(): void
    {
        Livewire::test(CreateImplementer::class)
            ->fillForm(['name' => 'Indus Water Trust', 'countries' => [$this->pakistan()->id], 'is_active' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('PRT-PAK-002', Implementer::where('name', 'Indus Water Trust')->value('code'));
    }

    public function test_agreement_codes_count_per_partner_and_year(): void
    {
        $hin = $this->hin();

        $second = $hin->agreements()->create(['title' => 'Addendum', 'valid_from' => '2026-06-01', 'valid_to' => '2026-12-31']);
        $next = $hin->agreements()->create(['title' => 'MoU 2027', 'valid_from' => '2027-01-01', 'valid_to' => '2027-12-31']);

        $this->assertSame('AGR-PAK-001-2026-02', $second->code);
        $this->assertSame('AGR-PAK-001-2027-01', $next->code);
    }

    public function test_a_rate_takes_its_agreements_term_and_follows_it_when_renewed(): void
    {
        $hin = $this->hin();
        $agreement = $hin->agreements()->create(['title' => 'MoU 2027', 'valid_from' => '2027-01-01', 'valid_to' => '2027-12-31']);

        Livewire::test(PricesRelationManager::class, ['ownerRecord' => $hin, 'pageClass' => EditImplementer::class])
            ->callAction(TestAction::make('create')->table(), data: [
                'country_id' => $this->pakistan()->id,
                'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
                'price' => 900, 'currency' => 'USD',
                'agreement_id' => $agreement->id,
            ])
            ->assertHasNoActionErrors();

        $rate = ImplementerPrice::where('agreement_id', $agreement->id)->sole();
        $this->assertSame('2027-01-01', $rate->valid_from->toDateString());
        $this->assertSame('2027-12-31', $rate->valid_to->toDateString());

        $agreement->update(['valid_to' => '2028-06-30']);

        $this->assertSame('2028-06-30', $rate->refresh()->valid_to->toDateString());
    }

    public function test_the_team_hears_once_two_months_before_an_agreement_ends(): void
    {
        $programmes = User::factory()->create(['role' => UserRole::Programmes]);
        $finance = User::factory()->create(['role' => UserRole::Finance]);
        $hin = $this->hin();

        $soon = $hin->agreements()->create(['title' => 'Ends soon', 'valid_from' => '2026-01-01', 'valid_to' => '2026-12-15']);
        $hin->agreements()->create(['title' => 'Ends later', 'valid_from' => '2026-01-01', 'valid_to' => '2027-03-31']);
        $hin->agreements()->create(['title' => 'Already over', 'valid_from' => '2025-01-01', 'valid_to' => '2026-10-01']);

        // The seeded MoU ends 31 Dec 2026, also inside two months.
        $this->assertSame(2, app(WarnOfExpiringAgreements::class)->handle());
        $this->assertSame(0, app(WarnOfExpiringAgreements::class)->handle(), 'An agreement was announced twice.');

        $titles = $programmes->notifications()->pluck('data')->pluck('title');
        $this->assertContains("Agreement {$soon->code} needs renewing", $titles);
        $this->assertSame(0, $finance->notifications()->count(), 'Finance does not manage rates or projects.');
    }

    public function test_renewing_clears_the_warning_so_the_new_end_date_is_announced_too(): void
    {
        $agreement = $this->hin()->agreements()->sole();
        app(WarnOfExpiringAgreements::class)->handle();
        $this->assertNotNull($agreement->refresh()->renewal_notified_at);

        $agreement->update(['valid_to' => '2027-12-31']);
        $this->assertNull($agreement->refresh()->renewal_notified_at);

        Carbon::setTestNow('2027-11-01 09:00:00');
        $this->assertSame(1, app(WarnOfExpiringAgreements::class)->handle());
    }

    public function test_the_command_runs_on_the_schedule(): void
    {
        $this->artisan('wms:agreement-renewals')->assertSuccessful();

        $this->assertNotNull(ImplementerAgreement::sole()->renewal_notified_at);
    }
}

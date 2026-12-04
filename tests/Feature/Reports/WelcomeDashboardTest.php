<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Domain\Report\Support\DashboardFilters;
use App\Domain\Report\Support\WelcomeFigures;
use App\Enums\UserRole;
use App\Filament\Pages\Dashboard;
use App\Filament\Widgets\ProjectOverview;
use App\Filament\Widgets\WellsMap;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Welcome's filters, wells map and PDF, as the CRS dashboard has them
 * (client, 3 December 2026).
 */
class WelcomeDashboardTest extends TestCase
{
    use RefreshDatabase;

    private int $pakistan;

    private int $ghana;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class, StageDeliverableSeeder::class]);
        $this->actingAs(User::factory()->create(['role' => UserRole::Operations]));

        $this->pakistan = Country::where('iso_code', 'PK')->value('id');
        $this->ghana = Country::where('iso_code', 'GH')->value('id');
    }

    private function well(string $projectId, int $country, string $source = 'gift', string $status = 'construction'): Project
    {
        return Project::create([
            'project_id' => $projectId,
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'country_id' => $country,
            'status' => $status,
            'payment_status' => 'not_funded',
            'entry_source' => $source,
        ]);
    }

    public function test_an_imported_well_counts_in_its_project_ids_year(): void
    {
        $old = $this->well('P-IH-WSH-2024-00002', $this->pakistan, 'imported', 'closed');
        $new = $this->well('P-PK-WSH-'.now()->year.'-00010', $this->pakistan);

        $in2024 = DashboardFilters::apply(Project::query(), ['year' => 2024])->pluck('id')->all();
        $thisYear = DashboardFilters::apply(Project::query(), ['year' => now()->year])->pluck('id')->all();

        $this->assertSame([$old->id], $in2024);
        $this->assertSame([$new->id], $thisYear);
        $this->assertSame(2024, DashboardFilters::yearOf($old));

        // And the Completed card draws it in 2024, though it has no closing date.
        $bars = collect((new WelcomeFigures)->completed()['bars'])->pluck('value', 'label');
        $this->assertSame(1, $bars['2024'] ?? null);
    }

    public function test_the_filters_narrow_the_cards_and_the_map(): void
    {
        $this->well('P-PK-WSH-2026-00001', $this->pakistan);
        $this->well('P-PK-WSH-2026-00002', $this->pakistan);
        $this->well('GHA-SW-2026-0001', $this->ghana);

        $all = (new WelcomeFigures)->byCountry();
        $this->assertSame(['Pakistan', 'Ghana'], array_column($all, 'name'));
        $this->assertSame(2, $all[0]['wells']);
        $this->assertNotNull($all[0]['lat']);

        $ghana = new WelcomeFigures(['country_id' => $this->ghana]);
        $this->assertSame(1, $ghana->active()['count']);
        $this->assertSame(['Ghana'], array_column($ghana->byCountry(), 'name'));

        Livewire::test(ProjectOverview::class, ['pageFilters' => ['country_id' => $this->ghana]])
            ->assertViewHas('active', fn (array $active): bool => $active['count'] === 1);

        Livewire::test(WellsMap::class)
            ->assertSee('Pakistan')
            ->assertSee('Ghana');
    }

    public function test_welcome_offers_the_filters_and_the_pdf(): void
    {
        Livewire::test(Dashboard::class)
            ->assertSee('All wells · all years')
            ->assertSee('Download PDF');
    }

    public function test_the_pdf_view_follows_the_filters_and_is_for_staff_only(): void
    {
        $this->well('P-PK-WSH-2026-00001', $this->pakistan);
        $this->well('GHA-SW-2026-0001', $this->ghana);

        $this->get(route('welcome.print', ['country_id' => $this->ghana]))
            ->assertOk()
            ->assertSee('Water wells overview')
            ->assertSee('Ghana')
            ->assertDontSee('Pakistan');

        $this->actingAs(User::factory()->create(['role' => UserRole::Partner]));
        $this->get(route('welcome.print'))->assertForbidden();
    }
}

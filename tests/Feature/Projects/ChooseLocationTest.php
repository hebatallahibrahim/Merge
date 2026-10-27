<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\Region;
use App\Domain\Project\Models\WellType;
use App\Enums\UserRole;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Choose location records the whole place in one step, not just the country. */
class ChooseLocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_country_province_village_and_gps_are_saved_together(): void
    {
        $this->withoutVite();
        $this->seed(ReferenceDataSeeder::class);
        $this->actingAs(User::factory()->create(['role' => UserRole::Operations]));

        $pakistan = Country::where('iso_code', 'PK')->firstOrFail();
        $sindh = Region::where('country_id', $pakistan->id)->where('name', 'Sindh')->firstOrFail();

        $project = Project::create([
            'project_id' => 'P-IH-WSH-2026-09001',
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'status' => 'donation_received',
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
        ]);

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->callAction('assignCountry', data: [
                'method' => 'assigned_by_manager',
                'country_id' => $pakistan->id,
                'region_id' => $sindh->id,
                'village' => 'Goth Allah Bux',
                'latitude' => '25.3960',
                'longitude' => '68.3578',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Location saved');

        $project->refresh();
        $this->assertSame('Location Assigned', $project->status->label());
        $this->assertSame('Country Assigned', $project->status->crmLabel(), 'Virtuous keeps its existing value.');
        $this->assertSame($sindh->id, $project->region_id);
        $this->assertSame('Goth Allah Bux', $project->village);
        $this->assertSame('25.3960000', (string) $project->latitude);
        $this->assertSame('68.3578000', (string) $project->longitude);
    }
}

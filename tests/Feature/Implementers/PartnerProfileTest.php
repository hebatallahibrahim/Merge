<?php

declare(strict_types=1);

namespace Tests\Feature\Implementers;

use App\Domain\Implementer\Models\Implementer;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Enums\UserRole;
use App\Filament\Resources\Implementers\ImplementerResource;
use App\Filament\Resources\Implementers\Pages\ListImplementers;
use App\Filament\Resources\Implementers\Pages\ViewImplementer;
use App\Filament\Resources\Implementers\RelationManagers\ProjectsRelationManager;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The client's Operations workflow (28 November 2026), partner
 * management: how many wells each partner has on the list (Screen 01),
 * and the partner's page with those wells (Screen 03).
 */
class PartnerProfileTest extends TestCase
{
    use RefreshDatabase;

    private Implementer $partner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(ReferenceDataSeeder::class);
        $this->actingAs(User::factory()->create(['role' => UserRole::Operations]));

        $this->partner = Implementer::create(['name' => 'Hope Water Partners', 'is_active' => true]);
    }

    private function well(?Implementer $partner, string $status = 'contracted', string $id = ''): Project
    {
        return Project::create([
            'project_id' => $id ?: 'P-IH-WSH-2026-0'.random_int(1000, 9999),
            'implementer_id' => $partner?->getKey(),
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'country_id' => Country::where('iso_code', 'PK')->value('id'),
            'village' => 'Chak 42',
            'status' => $status,
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
        ]);
    }

    public function test_the_list_counts_each_partners_wells_and_opens_their_page(): void
    {
        $this->well($this->partner);
        $this->well($this->partner, 'drilling');
        $idle = Implementer::create(['name' => 'Idle Partner', 'is_active' => true]);

        Livewire::test(ListImplementers::class)
            ->assertTableColumnStateSet('projects_count', 2, $this->partner)
            ->assertTableColumnStateSet('projects_count', 0, $idle);

        $this->get(ImplementerResource::getUrl('view', ['record' => $this->partner]))
            ->assertOk()
            ->assertSee('Hope Water Partners')
            ->assertSee('Assigned projects');
    }

    public function test_the_partner_page_lists_only_its_wells_with_search_and_stage_filter(): void
    {
        $contracted = $this->well($this->partner, 'contracted', 'P-IH-WSH-2026-01111');
        $drilling = $this->well($this->partner, 'drilling', 'P-IH-WSH-2026-02222');
        $someoneElse = $this->well(Implementer::create(['name' => 'Other', 'is_active' => true]));
        $unassigned = $this->well(null, 'country_assigned');

        $tab = fn () => Livewire::test(ProjectsRelationManager::class, ['ownerRecord' => $this->partner, 'pageClass' => ViewImplementer::class]);

        $tab()
            ->assertCanSeeTableRecords([$contracted, $drilling])
            ->assertCanNotSeeTableRecords([$someoneElse, $unassigned]);

        $tab()->searchTable('02222')
            ->assertCanSeeTableRecords([$drilling])
            ->assertCanNotSeeTableRecords([$contracted]);

        $tab()->filterTable('status', ['drilling'])
            ->assertCanSeeTableRecords([$drilling])
            ->assertCanNotSeeTableRecords([$contracted]);
    }

    public function test_a_partner_login_cannot_open_the_partner_pages(): void
    {
        $login = User::factory()->create(['role' => UserRole::Partner, 'implementer_id' => $this->partner->getKey()]);

        $this->actingAs($login)
            ->get(ImplementerResource::getUrl('view', ['record' => $this->partner]))
            ->assertForbidden();
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Domain\Donation\Models\Donation;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Project\Models\Project as Well;
use App\Enums\UserRole;
use App\Models\User;
use App\Platform\Search\PlatformSearch;
use App\Platform\Search\PlatformSearchProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** One search across both modules: the launcher box and Ctrl K (merge mockup). */
class PlatformSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        // Inserted directly: the CRS model numbers new programmes itself.
        DB::table('crs_projects')->insert([
            'project_code' => 'P-IH-WSH-2026-00700',
            'serial_no' => '700',
            'sub_code' => 'WSH',
            'title' => 'Deep water wells, Tharparkar',
            'donate_type' => 'Cash',
            'award_amount' => 48000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('partners')->insert(['name' => 'Tharparkar Water Trust', 'created_at' => now(), 'updated_at' => now()]);

        Well::create(['project_id' => 'P-IH-WSH-2026-00701', 'status' => 'drilling', 'payment_status' => 'not_funded', 'village' => 'Tharparkar East']);
    }

    private function account(?UserRole $wells, bool $crs = false, array $attributes = []): User
    {
        $user = User::factory()->create(['role' => $wells, ...$attributes]);

        if ($crs) {
            Role::findOrCreate('programs_operation', 'web')->givePermissionTo(
                Permission::findOrCreate('ViewAny:Project', 'web'),
                Permission::findOrCreate('ViewAny:Partner', 'web'),
            );
            $user->assignRole('programs_operation');
        }

        return $user;
    }

    /** @return array<string, list<string>> */
    private function found(string $query, User $user): array
    {
        return collect(app(PlatformSearch::class)->search($query, $user))
            ->mapWithKeys(fn (array $group): array => [$group['label'] => array_column($group['results'], 'title')])
            ->all();
    }

    public function test_someone_with_both_modules_finds_wells_programmes_and_partners(): void
    {
        $found = $this->found('Tharparkar', $this->account(UserRole::Operations, crs: true));

        $this->assertSame(['P-IH-WSH-2026-00701'], $found['Wells']);
        $this->assertSame(['P-IH-WSH-2026-00700 · Deep water wells, Tharparkar'], $found['Programmes']);
        $this->assertSame(['Tharparkar Water Trust'], $found['Partners']);
    }

    public function test_a_gift_is_found_by_its_donor(): void
    {
        Donation::create(['reference' => 'DON-2026-00090', 'donor_name' => 'Amina Yusuf', 'amount' => 500, 'currency' => 'USD', 'received_at' => now()]);

        $this->assertSame(['DON-2026-00090'], $this->found('Amina', $this->account(UserRole::Operations))['Gifts']);
    }

    public function test_each_person_searches_only_the_modules_they_open(): void
    {
        $this->assertSame(['Programmes', 'Partners'], array_keys($this->found('Tharparkar', $this->account(null, crs: true))));
        $this->assertSame(['Wells'], array_keys($this->found('Tharparkar', $this->account(UserRole::Operations))));
    }

    public function test_a_partner_finds_only_its_own_wells(): void
    {
        $theirs = Implementer::create(['name' => 'Other partner']);
        $partner = $this->account(UserRole::Partner, attributes: ['implementer_id' => $theirs->id]);

        $this->assertSame([], $this->found('Tharparkar', $partner));

        Well::where('project_id', 'P-IH-WSH-2026-00701')->update(['implementer_id' => $theirs->id]);

        $this->assertSame(['Wells' => ['P-IH-WSH-2026-00701']], $this->found('Tharparkar', $partner));
    }

    public function test_one_letter_searches_nothing(): void
    {
        $this->assertSame([], $this->found('T', $this->account(UserRole::Operations, crs: true)));
    }

    public function test_the_launcher_shows_results_from_both_modules(): void
    {
        $this->actingAs($this->account(UserRole::Operations, crs: true))
            ->get('/?q=Tharparkar')
            ->assertOk()
            ->assertSee('WMS · Wells')
            ->assertSee('P-IH-WSH-2026-00701')
            ->assertSee('CRS · Programmes')
            ->assertSee('Deep water wells, Tharparkar');
    }

    public function test_ctrl_k_in_a_module_lists_both_modules(): void
    {
        $this->actingAs($this->account(UserRole::Operations, crs: true));

        $categories = (new PlatformSearchProvider)->getResults('Tharparkar')->getCategories();

        $this->assertSame(['WMS · Wells', 'CRS · Programmes', 'CRS · Partners'], $categories->keys()->all());
    }
}

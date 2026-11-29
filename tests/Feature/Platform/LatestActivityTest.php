<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Crs\Models\Project as Programme;
use App\Domain\Project\Models\Project as Well;
use App\Domain\Project\Models\ProjectStatusHistory;
use App\Enums\UserRole;
use App\Models\User;
use App\Platform\Activity\LatestActivity;
use App\Platform\Module;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The launcher's latest activity across both modules (merge mockup). */
class LatestActivityTest extends TestCase
{
    use RefreshDatabase;

    private User $amina;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->amina = User::factory()->create(['name' => 'Amina Yusuf']);

        $well = Well::create(['project_id' => 'P-IH-WSH-2026-00801', 'status' => 'drilling', 'payment_status' => 'not_funded']);
        ProjectStatusHistory::create([
            'project_id' => $well->id, 'from_status' => 'contracted', 'to_status' => 'drilling',
            'changed_by' => $this->amina->id, 'changed_at' => now()->subHours(2),
        ]);

        // Inserted directly: the CRS model numbers new programmes itself.
        $programme = Programme::findOrFail(DB::table('crs_projects')->insertGetId([
            'project_code' => 'P-IH-EDU-2026-00802', 'serial_no' => '802', 'sub_code' => 'EDU',
            'title' => 'School books', 'donate_type' => 'Cash', 'award_amount' => 900,
            'created_at' => now(), 'updated_at' => now(),
        ]));
        activity()->performedOn($programme)->causedBy($this->amina)->event('updated')->log('updated');

        // Never in the feed: a sign-in.
        activity()->causedBy($this->amina)->log('logged in');
    }

    private function account(?UserRole $wells, bool $crs = false, array $attributes = []): User
    {
        $user = User::factory()->create(['role' => $wells, ...$attributes]);

        if ($crs) {
            Role::findOrCreate('programs_operation', 'web')->givePermissionTo(Permission::findOrCreate('ViewAny:Project', 'web'));
            $user->assignRole('programs_operation');
        }

        return $user;
    }

    public function test_it_lists_both_modules_newest_first_without_sign_ins(): void
    {
        $items = app(LatestActivity::class)->for($this->account(UserRole::Operations, crs: true));

        $this->assertSame(['P-IH-EDU-2026-00802 updated', 'P-IH-WSH-2026-00801 moved to Drilling'], array_column($items, 'text'));
        $this->assertSame([Module::Crs, Module::Wells], array_column($items, 'module'));
        $this->assertSame('Amina Yusuf', $items[1]['by']);
        $this->assertStringContainsString('/wells/projects/', $items[1]['url']);
    }

    public function test_each_person_sees_only_the_modules_they_open(): void
    {
        $this->assertSame(['P-IH-EDU-2026-00802 updated'], array_column(app(LatestActivity::class)->for($this->account(null, crs: true)), 'text'));
        $this->assertSame(['P-IH-WSH-2026-00801 moved to Drilling'], array_column(app(LatestActivity::class)->for($this->account(UserRole::Operations)), 'text'));
        $this->assertSame([], app(LatestActivity::class)->for($this->account(UserRole::Partner)));
    }

    public function test_the_launcher_shows_the_latest_activity(): void
    {
        $this->actingAs($this->account(UserRole::Operations, crs: true))
            ->get('/')
            ->assertOk()
            ->assertSee('Latest activity')
            ->assertSee('P-IH-WSH-2026-00801 moved to Drilling')
            ->assertSee('P-IH-EDU-2026-00802 updated')
            ->assertDontSee('logged in');
    }
}

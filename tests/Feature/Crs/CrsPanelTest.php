<?php

declare(strict_types=1);

namespace Tests\Feature\Crs;

use App\Crs\Models\User as CrsUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CrsPanelTest extends TestCase
{
    use RefreshDatabase;

    private function crsAdmin(): User
    {
        // CRS pages check Shield permissions; super_admin holds them as rows, not via a gate.
        Role::findOrCreate('super_admin', 'web')
            ->givePermissionTo(Permission::findOrCreate('View:Dashboard', 'web'));

        $user = User::factory()->create(['email' => 'admin@crs.test', 'role' => null]);
        $user->assignRole('super_admin');

        return $user;
    }

    public function test_crs_code_gets_the_shared_user_model(): void
    {
        $this->crsAdmin();

        $this->assertSame(User::class, (new CrsUser)::class);
        $this->assertInstanceOf(CrsUser::class, CrsUser::query()->where('email', 'admin@crs.test')->first());
        $this->assertDatabaseHas('users', ['email' => 'admin@crs.test', 'role' => null]);
    }

    public function test_a_crs_admin_can_open_the_crs_dashboard(): void
    {
        $this->actingAs($this->crsAdmin())
            ->get('/crs')
            ->assertOk()
            // The switcher only shows for someone with both modules.
            ->assertDontSee('Switch module');
    }

    public function test_a_guest_is_sent_to_the_one_sign_in(): void
    {
        $this->get('/crs')->assertRedirect('/admin/login');
    }

    public function test_a_wells_only_account_cannot_open_the_crs(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/crs')
            ->assertForbidden();
    }

    public function test_a_crs_only_account_cannot_open_the_wells(): void
    {
        $this->actingAs($this->crsAdmin())
            ->get('/admin')
            ->assertForbidden();
    }
}

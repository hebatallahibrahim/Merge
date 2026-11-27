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

    private function crsAdmin(): CrsUser
    {
        // CRS pages check Shield permissions; super_admin holds them as rows, not via a gate.
        Role::findOrCreate('super_admin', 'web')
            ->givePermissionTo(Permission::findOrCreate('View:Dashboard', 'web'));

        $user = CrsUser::create([
            'name' => 'CRS admin',
            'email' => 'admin@crs.test',
            'password' => 'secret-password',
        ]);
        $user->assignRole('super_admin');

        return $user;
    }

    public function test_crs_accounts_live_in_their_own_table(): void
    {
        $this->crsAdmin();

        $this->assertDatabaseHas('crs_users', ['email' => 'admin@crs.test']);
        $this->assertDatabaseMissing('users', ['email' => 'admin@crs.test']);
    }

    public function test_a_crs_admin_can_open_the_crs_dashboard(): void
    {
        $this->actingAs($this->crsAdmin(), 'crs')
            ->get('/crs')
            ->assertOk();
    }

    public function test_a_guest_is_sent_to_the_crs_login(): void
    {
        $this->get('/crs')->assertRedirect('/crs/login');
    }

    public function test_a_wells_sign_in_does_not_open_the_crs(): void
    {
        $this->actingAs(User::factory()->create(), 'web')
            ->get('/crs')
            ->assertRedirect('/crs/login');
    }
}

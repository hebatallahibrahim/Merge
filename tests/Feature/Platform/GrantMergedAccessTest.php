<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Enums\UserRole;
use App\Models\User;
use App\Platform\GrantMergedAccess;
use App\Platform\Module;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Go-live access (client decision, 28 November 2026): everyone in the CRS
 * also opens Water Wells, and the admins are admins on both sides.
 */
class GrantMergedAccessTest extends TestCase
{
    use RefreshDatabase;

    private function crsUser(string $role): User
    {
        Role::findOrCreate($role, 'web');

        $user = User::factory()->create(['role' => null]);
        $user->assignRole($role);

        return $user;
    }

    public function test_any_crs_role_opens_the_crs(): void
    {
        // Role names the live CRS data uses but the CRS code never lists.
        $this->assertSame([Module::Crs], $this->crsUser('programs_operation')->modules());
        $this->assertSame([Module::Crs], $this->crsUser('compliance_manager')->modules());
        $this->assertSame([Module::Wells], User::factory()->create()->modules());
    }

    public function test_crs_users_get_the_matching_wells_role(): void
    {
        $super = $this->crsUser('super_admin');
        $admin = $this->crsUser('admin');
        $operations = $this->crsUser('programs_operation');
        $compliance = $this->crsUser('compliance_manager');
        $newRole = $this->crsUser('field_officer');

        $this->artisan('merge:grant-access')
            ->expectsOutput('5 CRS users can now open Water Wells')
            ->assertSuccessful();

        $this->assertSame(UserRole::Administrator, $super->fresh()->role);
        $this->assertSame(UserRole::Administrator, $admin->fresh()->role);
        $this->assertSame(UserRole::Operations, $operations->fresh()->role);
        $this->assertSame(UserRole::Viewer, $compliance->fresh()->role);
        // A role nobody has decided on opens the wells read-only.
        $this->assertSame(UserRole::Viewer, $newRole->fresh()->role);

        $this->assertSame([Module::Crs, Module::Wells], $operations->fresh()->modules());
    }

    public function test_the_strongest_crs_role_decides(): void
    {
        $this->assertSame(UserRole::Administrator, GrantMergedAccess::wellsRoleFor(['compliance_manager', 'admin']));
        $this->assertSame(UserRole::Operations, GrantMergedAccess::wellsRoleFor(['reporter', 'programs_operation']));
    }

    public function test_wells_admins_become_crs_super_admins_and_others_are_left_alone(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $wellsAdmin = User::factory()->create(['role' => UserRole::Administrator]);
        $finance = User::factory()->create(['role' => UserRole::Finance]);

        // A wells account that already had a CRS role keeps both as they are.
        $both = User::factory()->create(['role' => UserRole::Finance]);
        $both->assignRole(Role::findOrCreate('reporter', 'web'));

        $this->artisan('merge:grant-access')
            ->expectsOutput('1 wells Administrators are now CRS super_admin')
            ->assertSuccessful();

        $this->assertTrue($wellsAdmin->fresh()->hasRole('super_admin'));
        $this->assertFalse($finance->fresh()->hasCrsAccess());
        $this->assertSame(UserRole::Finance, $both->fresh()->role);
        $this->assertSame(['reporter'], $both->fresh()->getRoleNames()->all());
    }

    public function test_super_admin_gets_user_management_once(): void
    {
        $super = $this->crsUser('super_admin');

        $this->artisan('merge:grant-access')->expectsOutput('super_admin given View:UserManagement');
        $this->assertTrue($super->fresh()->can('View:UserManagement'));

        // Nothing left to do on a second run.
        $this->artisan('merge:grant-access')
            ->expectsOutput('0 CRS users can now open Water Wells')
            ->expectsOutput('super_admin already had View:UserManagement');
    }
}

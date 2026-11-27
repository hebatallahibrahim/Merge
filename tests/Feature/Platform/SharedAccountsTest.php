<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Crs\Filament\Resources\UserResource\Pages\ListUsers;
use App\Enums\UserRole;
use App\Filament\Resources\Staff\Pages\ManageStaff;
use App\Models\User;
use App\Platform\AccountRemoval;
use App\Platform\Module;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** One account opens both modules; neither module's admin can take it over alone. */
class SharedAccountsTest extends TestCase
{
    use RefreshDatabase;

    private function crsRole(User $user, string $role, array $permissions = []): User
    {
        $crsRole = Role::findOrCreate($role, 'web');

        foreach ($permissions as $permission) {
            $crsRole->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }

        $user->assignRole($crsRole);

        return $user;
    }

    public function test_removing_someone_from_one_module_keeps_the_other(): void
    {
        $both = $this->crsRole(User::factory()->create(['role' => UserRole::Finance]), 'reporter');

        AccountRemoval::remove($both, Module::Crs);
        $this->assertSame([Module::Wells], $both->fresh()->modules());

        $this->crsRole($both, 'reporter');
        AccountRemoval::remove($both->fresh(), Module::Wells);
        $this->assertSame([Module::Crs], $both->fresh()->modules());
        $this->assertNull($both->fresh()->role);
    }

    public function test_removing_someone_from_their_only_module_deletes_the_account(): void
    {
        $wellsOnly = User::factory()->create();

        AccountRemoval::remove($wellsOnly, Module::Wells);

        $this->assertModelMissing($wellsOnly);
    }

    public function test_only_someone_who_runs_both_modules_may_change_a_shared_sign_in(): void
    {
        $wellsAdmin = User::factory()->create(['role' => UserRole::Administrator]);
        $both = $this->crsRole(User::factory()->create(), 'reporter');
        $wellsOnly = User::factory()->create();

        $this->assertTrue($wellsAdmin->managesSignInOf($wellsOnly));
        $this->assertFalse($wellsAdmin->managesSignInOf($both));

        $this->crsRole($wellsAdmin, 'super_admin', ['ViewAny:User']);
        $this->assertTrue($wellsAdmin->fresh()->managesSignInOf($both));
    }

    public function test_the_wells_staff_screen_keeps_a_shared_account_when_deleting(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Administrator]);
        $both = $this->crsRole(User::factory()->create(['role' => UserRole::Viewer]), 'reporter');

        $this->actingAs($admin);

        Livewire::test(ManageStaff::class)->callTableAction('delete', $both);

        $this->assertModelExists($both);
        $this->assertNull($both->fresh()->role);
        $this->assertTrue($both->fresh()->hasRole('reporter'));
    }

    public function test_the_crs_users_screen_keeps_a_shared_account_when_deleting(): void
    {
        $crsAdmin = $this->crsRole(User::factory()->create(['role' => null]), 'admin', ['View:Dashboard', 'ViewAny:User', 'Delete:User']);
        $both = $this->crsRole(User::factory()->create(['role' => UserRole::Engineering]), 'reporter');
        $partner = User::factory()->create(['role' => UserRole::Partner]);

        Filament::setCurrentPanel('crs');
        $this->actingAs($crsAdmin);

        Livewire::test(ListUsers::class)
            // Partner logins belong to the wells partners.
            ->assertCanNotSeeTableRecords([$partner])
            ->callTableAction('delete', $both);

        $this->assertModelExists($both);
        $this->assertFalse($both->fresh()->hasRole('reporter'));
        $this->assertSame(UserRole::Engineering, $both->fresh()->role);
    }

    public function test_the_wells_staff_screen_cannot_change_a_shared_sign_in(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Administrator]);
        $both = $this->crsRole(User::factory()->create(['email' => 'both@example.test', 'role' => UserRole::Viewer]), 'reporter');

        $this->actingAs($admin);

        Livewire::test(ManageStaff::class)
            ->callTableAction('edit', $both, data: ['email' => 'taken-over@example.test', 'role' => UserRole::Finance->value]);

        $this->assertSame('both@example.test', $both->fresh()->email);
        $this->assertSame(UserRole::Finance, $both->fresh()->role);
    }
}

<?php

declare(strict_types=1);

namespace App\Platform;

use App\Enums\UserRole;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Go-live access, as the client decided on 28 November 2026:
 *
 * - Everyone in the CRS also opens Water Wells, with the matching role.
 * - The admins are the same people on both sides: a wells Administrator
 *   also becomes a CRS super_admin.
 * - super_admin gets View:UserManagement, which the CRS data lacks (its
 *   User Management screen answered 403 even to super admins).
 *
 * Only fills what is missing: a wells role already set, or CRS roles
 * already held, are left as they are. Safe to run again.
 */
final readonly class GrantMergedAccess
{
    /** CRS role => the wells role closest to it. */
    public const WELLS_ROLE_FOR = [
        'super_admin' => UserRole::Administrator,
        'admin' => UserRole::Administrator,
        'programs_operation' => UserRole::Operations,
        'data_entry' => UserRole::Operations,
        'compliance_manager' => UserRole::Viewer,
        'reporter' => UserRole::Viewer,
        'auditor' => UserRole::Viewer,
    ];

    /** Strongest first: someone with several CRS roles gets the strongest. */
    private const ORDER = [UserRole::Administrator, UserRole::Operations, UserRole::Viewer];

    /** @return array{wells: int, crs: int, permission: bool} */
    public function handle(): array
    {
        $permission = $this->grantUserManagement();

        $wells = 0;
        User::query()->whereNull('role')->whereHas('roles')->with('roles')->each(function (User $user) use (&$wells): void {
            $user->role = self::wellsRoleFor($user->getRoleNames()->all());
            $user->save();
            $wells++;
        });

        $crs = 0;
        if (Role::query()->where('name', 'super_admin')->where('guard_name', 'web')->exists()) {
            User::query()->where('role', UserRole::Administrator->value)->whereDoesntHave('roles')->each(function (User $user) use (&$crs): void {
                $user->assignRole('super_admin');
                $crs++;
            });
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return ['wells' => $wells, 'crs' => $crs, 'permission' => $permission];
    }

    /** @param  list<string>  $crsRoles */
    public static function wellsRoleFor(array $crsRoles): UserRole
    {
        // A role the CRS adds later opens the wells read-only until someone decides.
        $mapped = array_map(fn (string $role): UserRole => self::WELLS_ROLE_FOR[$role] ?? UserRole::Viewer, $crsRoles);

        foreach (self::ORDER as $role) {
            if (in_array($role, $mapped, true)) {
                return $role;
            }
        }

        return UserRole::Viewer;
    }

    /** @return bool  True when the permission had to be given. */
    private function grantUserManagement(): bool
    {
        $role = Role::query()->where('name', 'super_admin')->where('guard_name', 'web')->first();

        if ($role === null) {
            return false;
        }

        $permission = Permission::findOrCreate('View:UserManagement', 'web');

        if ($role->hasPermissionTo($permission)) {
            return false;
        }

        $role->givePermissionTo($permission);

        return true;
    }
}

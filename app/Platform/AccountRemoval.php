<?php

declare(strict_types=1);

namespace App\Platform;

use App\Models\User;

/**
 * "Delete" on a module's users screen. One account serves both modules, so
 * removing someone from one module must not lock them out of the other:
 * only that module's access goes. The account itself is deleted only when
 * it opens nothing else.
 */
final class AccountRemoval
{
    /** @return bool whether it worked, as Filament's delete actions expect */
    public static function remove(User $user, Module $from): bool
    {
        $elsewhere = array_filter($user->modules(), fn (Module $module): bool => $module !== $from);

        if ($elsewhere === []) {
            return (bool) $user->delete();
        }

        match ($from) {
            // Every spatie role is a CRS role; the wells role is its own column.
            Module::Crs => $user->syncRoles([]),
            Module::Wells => $user->forceFill(['role' => null, 'staff_permissions' => null, 'partner_permissions' => null])->save(),
        };

        return true;
    }
}

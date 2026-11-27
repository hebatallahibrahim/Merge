<?php

declare(strict_types=1);

namespace App\Platform;

use App\Models\User;

/**
 * Name, email and password belong to both modules at once. On either users
 * screen they are locked unless the person editing runs the accounts of
 * every module the account opens, so an admin of one module cannot take
 * over an account in the other.
 */
final class SignInDetails
{
    public const LOCKED_HINT = 'This account also opens the other module: its name, email and password are changed by someone who runs both.';

    public static function lockedFor(?User $account): bool
    {
        $editor = auth()->user();

        return $account !== null && (! $editor instanceof User || ! $editor->managesSignInOf($account));
    }
}

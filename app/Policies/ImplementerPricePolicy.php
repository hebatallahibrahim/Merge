<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Implementer\Models\ImplementerPrice;
use App\Enums\UserRole;
use App\Models\User;

/**
 * Agreed rates set what every new contract costs, so only rate managers change them.
 *
 * Everyone with an account can read. Bulk delete is kept to
 * Administrators because it removes many records in one click.
 */
class ImplementerPricePolicy
{
    public function viewAny(User $user): bool
    {
        // A partner sees its own wells and nothing of the charity's set-up.
        return ! $user->isPartner();
    }

    public function view(User $user, ImplementerPrice $price): bool
    {
        // A partner sees its own wells and nothing of the charity's set-up.
        return ! $user->isPartner();
    }

    public function create(User $user): bool
    {
        return $user->role->managesRates();
    }

    public function update(User $user, ImplementerPrice $price): bool
    {
        return $user->role->managesRates();
    }

    public function delete(User $user, ImplementerPrice $price): bool
    {
        return $user->role->managesRates();
    }

    public function deleteAny(User $user): bool
    {
        return $user->role === UserRole::Administrator;
    }
}

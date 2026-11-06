<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Implementer\Models\ImplementerAgreement;
use App\Enums\UserRole;
use App\Models\User;

/**
 * Agreements carry the rates every new contract costs, so only rate managers change them.
 *
 * Everyone with an account can read. Bulk delete is kept to
 * Administrators because it removes many records in one click.
 */
class ImplementerAgreementPolicy
{
    public function viewAny(User $user): bool
    {
        // A partner sees its own wells and nothing of the charity's set-up.
        return ! $user->isPartner();
    }

    public function view(User $user, ImplementerAgreement $agreement): bool
    {
        // A partner sees its own wells and nothing of the charity's set-up.
        return ! $user->isPartner();
    }

    public function create(User $user): bool
    {
        return $user->role->managesRates();
    }

    public function update(User $user, ImplementerAgreement $agreement): bool
    {
        return $user->role->managesRates();
    }

    public function delete(User $user, ImplementerAgreement $agreement): bool
    {
        return $user->role->managesRates();
    }

    public function deleteAny(User $user): bool
    {
        return $user->role === UserRole::Administrator;
    }
}

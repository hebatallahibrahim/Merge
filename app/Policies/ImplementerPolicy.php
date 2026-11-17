<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Implementer\Models\Implementer;
use App\Enums\UserRole;
use App\Models\User;

/**
 * Partners are chosen and contracted by whoever runs projects.
 *
 * Everyone with an account can read. Bulk delete is kept to
 * Administrators because it removes many records in one click.
 */
class ImplementerPolicy
{
    public function viewAny(User $user): bool
    {
        // A partner sees its own wells and nothing of the charity's set-up.
        return ! $user->isPartner();
    }

    public function view(User $user, Implementer $implementer): bool
    {
        // A partner sees its own wells and nothing of the charity's set-up.
        return ! $user->isPartner();
    }

    public function create(User $user): bool
    {
        return $user->role->managesProjects();
    }

    /**
     * Agreed rates are kept on the partner's edit page, so rate managers
     * (Programmes) must be able to open it. The rates tab itself is still
     * limited to them by ImplementerPricePolicy.
     */
    public function update(User $user, Implementer $implementer): bool
    {
        return $user->role->managesProjects() || $user->role->managesRates();
    }

    public function delete(User $user, Implementer $implementer): bool
    {
        return $user->role->managesProjects();
    }

    public function deleteAny(User $user): bool
    {
        return $user->role === UserRole::Administrator;
    }
}

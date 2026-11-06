<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Sponsorship\Models\SponsorshipItem;
use App\Enums\UserRole;
use App\Models\User;

/**
 * Form items decide which gifts open projects, so they belong to whoever runs projects.
 *
 * Everyone with an account can read. Bulk delete is kept to
 * Administrators because it removes many records in one click.
 */
class SponsorshipItemPolicy
{
    public function viewAny(User $user): bool
    {
        // A partner sees its own wells and nothing of the charity's set-up.
        return ! $user->isPartner();
    }

    public function view(User $user, SponsorshipItem $item): bool
    {
        // A partner sees its own wells and nothing of the charity's set-up.
        return ! $user->isPartner();
    }

    public function create(User $user): bool
    {
        return $user->role->managesProjects();
    }

    public function update(User $user, SponsorshipItem $item): bool
    {
        return $user->role->managesProjects();
    }

    public function delete(User $user, SponsorshipItem $item): bool
    {
        return $user->role->managesProjects();
    }

    public function deleteAny(User $user): bool
    {
        return $user->role === UserRole::Administrator;
    }
}

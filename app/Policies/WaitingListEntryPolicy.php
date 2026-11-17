<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\WaitingList\Models\WaitingListEntry;
use App\Enums\UserRole;
use App\Models\User;

/**
 * The waiting list decides where unassigned gifts go, so it belongs to whoever runs projects.
 *
 * Everyone with an account can read. Bulk delete is kept to
 * Administrators because it removes many records in one click.
 */
class WaitingListEntryPolicy
{
    public function viewAny(User $user): bool
    {
        // A partner sees its own wells and nothing of the charity's set-up.
        return ! $user->isPartner();
    }

    public function view(User $user, WaitingListEntry $entry): bool
    {
        // A partner sees its own wells and nothing of the charity's set-up.
        return ! $user->isPartner();
    }

    public function create(User $user): bool
    {
        return $user->role->managesProjects();
    }

    public function update(User $user, WaitingListEntry $entry): bool
    {
        return $user->role->managesProjects();
    }

    public function delete(User $user, WaitingListEntry $entry): bool
    {
        return $user->role->managesProjects();
    }

    public function deleteAny(User $user): bool
    {
        return $user->role === UserRole::Administrator;
    }
}

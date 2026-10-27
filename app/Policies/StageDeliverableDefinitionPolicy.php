<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Engineering\Models\StageDeliverableDefinition;
use App\Enums\UserRole;
use App\Models\User;

/**
 * What each engineering stage asks for. Changing it changes every project's checklist.
 *
 * Everyone with an account can read. Bulk delete is kept to
 * Administrators because it removes many records in one click.
 */
class StageDeliverableDefinitionPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, StageDeliverableDefinition $definition): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->role->managesProjects();
    }

    public function update(User $user, StageDeliverableDefinition $definition): bool
    {
        return $user->role->managesProjects();
    }

    public function delete(User $user, StageDeliverableDefinition $definition): bool
    {
        return $user->role->managesProjects();
    }

    public function deleteAny(User $user): bool
    {
        return $user->role === UserRole::Administrator;
    }
}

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
        // A partner sees its own wells and nothing of the charity's set-up.
        return ! $user->isPartner();
    }

    public function view(User $user, StageDeliverableDefinition $definition): bool
    {
        // A partner sees its own wells and nothing of the charity's set-up.
        return ! $user->isPartner();
    }

    public function create(User $user): bool
    {
        return $user->role->managesProjects();
    }

    /**
     * An item belonging to a template is that template's evidence rule,
     * so it follows the template's rule: Engineering only.
     */
    public function update(User $user, StageDeliverableDefinition $definition): bool
    {
        return $definition->isTemplateItem()
            ? $user->role->approvesEngineering()
            : $user->role->managesProjects();
    }

    public function delete(User $user, StageDeliverableDefinition $definition): bool
    {
        return $this->update($user, $definition);
    }

    public function deleteAny(User $user): bool
    {
        return $user->role === UserRole::Administrator;
    }
}

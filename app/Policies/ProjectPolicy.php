<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Project\Models\Project;
use App\Enums\UserRole;
use App\Models\User;

/**
 * Everyone with an account can read. Changing anything requires a role
 * that owns that part of the process.
 */
class ProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Project $project): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->role->managesProjects();
    }

    public function update(User $user, Project $project): bool
    {
        return $user->role->managesProjects();
    }

    public function delete(User $user, Project $project): bool
    {
        return $user->role === UserRole::Administrator;
    }

    /** Bulk delete removes many wells and their history in one click. */
    public function deleteAny(User $user): bool
    {
        return $user->role === UserRole::Administrator;
    }

    /** Assign country, assign partner, advance stages. */
    public function manageLifecycle(User $user, Project $project): bool
    {
        return $user->role->managesProjects();
    }

    public function approveEngineering(User $user, Project $project): bool
    {
        return $user->role->approvesEngineering();
    }

    public function recordPayment(User $user, Project $project): bool
    {
        return $user->role->managesPayments();
    }
}

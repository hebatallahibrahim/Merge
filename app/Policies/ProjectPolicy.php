<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Project\Models\Project;
use App\Enums\UserRole;
use App\Models\User;

/**
 * Everyone with an account can read. Changing anything requires a role
 * that owns that part of the process.
 *
 * A partner reads only the wells it is building, and on those may hand
 * in the evidence and accept the agreement (6 November 2026).
 */
class ProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Project $project): bool
    {
        return ! $user->isPartner() || $user->isPartnerFor($project);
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

    /**
     * Hand in photos, documents and forms for a stage, and send it for
     * review. Signing it off stays with the charity.
     */
    public function submitEvidence(User $user, Project $project): bool
    {
        return $user->role->approvesEngineering()
            || $user->role->managesProjects()
            || $user->isPartnerFor($project);
    }

    /** Accept the well's agreement, on behalf of the partner named in it. */
    public function acceptAgreement(User $user, Project $project): bool
    {
        return $user->isPartnerFor($project);
    }
}

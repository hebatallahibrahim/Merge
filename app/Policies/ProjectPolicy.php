<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Project\Models\Project;
use App\Enums\PartnerPermission;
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
     * Hand in photos, documents and forms for a stage. Signing it off
     * stays with the charity.
     */
    public function submitEvidence(User $user, Project $project): bool
    {
        return $user->role->approvesEngineering()
            || $user->role->managesProjects()
            || $user->partnerMay($project, PartnerPermission::HandInEvidence);
    }

    /** The partner telling the charity a stage is ready to check. */
    public function sendForReview(User $user, Project $project): bool
    {
        return $user->partnerMay($project, PartnerPermission::SendForReview);
    }

    /** Read and print the well's agreement. The charity's staff always may. */
    public function viewAgreement(User $user, Project $project): bool
    {
        return $user->isPartner()
            ? $user->partnerMay($project, PartnerPermission::ViewAgreement)
            : true;
    }

    /** Accept the well's agreement, on behalf of the partner named in it. */
    public function acceptAgreement(User $user, Project $project): bool
    {
        return $user->partnerMay($project, PartnerPermission::AcceptAgreement);
    }

    /**
     * The Payments, Documents and Technical changes tabs. Open to the
     * charity's staff; to a partner login as ticked on it.
     */
    public function viewTab(User $user, Project $project, PartnerPermission $tab): bool
    {
        return $user->isPartner() ? $user->partnerMay($project, $tab) : true;
    }
}

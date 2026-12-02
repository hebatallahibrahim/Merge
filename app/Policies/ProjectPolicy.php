<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Project\Actions\ReopenArchivedProject;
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

    /**
     * A closed or cancelled well's record is settled (the client's status
     * list: "Closed: restrict edits"); an Administrator can still correct it
     * until it is archived.
     */
    public function update(User $user, Project $project): bool
    {
        if ($project->isArchived() || ! $user->role->managesProjects()) {
            return false;
        }

        return ! $project->status->isTerminal() || $user->role === UserRole::Administrator;
    }

    /**
     * Deleting removes a well's payments, contract and stage history with it
     * (the foreign keys cascade), so only a well entered by mistake can go:
     * still at its first stage, no money recorded, no contract, and no stage
     * move in its history. Imported historical wells arrive past the first
     * stage, so they are kept. Any other well is cancelled or archived
     * instead (audit R-05).
     */
    public function delete(User $user, Project $project): bool
    {
        return $user->role === UserRole::Administrator
            && ! $project->isArchived()
            && $project->getRawOriginal('status') === 'donation_received'
            && ! $project->payments()->exists()
            && ! $project->reconciliations()->exists()
            && ! $project->contract()->exists()
            && ! $project->statusHistory()->whereNotNull('from_status')->exists();
    }

    /** Bulk delete removes many wells and their history in one click. */
    public function deleteAny(User $user): bool
    {
        return $user->role === UserRole::Administrator;
    }

    /** Assign country, assign partner, advance stages. */
    public function manageLifecycle(User $user, Project $project): bool
    {
        return $user->role->managesProjects() && ! $project->isArchived();
    }

    public function approveEngineering(User $user, Project $project): bool
    {
        return $user->role->approvesEngineering() && ! $project->isArchived();
    }

    public function recordPayment(User $user, Project $project): bool
    {
        return $user->role->managesPayments() && ! $project->isArchived();
    }

    /**
     * Hand in photos, documents and forms for a stage. Signing it off
     * stays with the charity.
     */
    public function submitEvidence(User $user, Project $project): bool
    {
        return ! $project->isArchived() && ($user->role->approvesEngineering()
            || $user->role->managesProjects()
            || $user->partnerMay($project, PartnerPermission::HandInEvidence));
    }

    /** The partner telling the charity a stage is ready to check. */
    public function sendForReview(User $user, Project $project): bool
    {
        return ! $project->isArchived() && $user->partnerMay($project, PartnerPermission::SendForReview);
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
        return ! $project->isArchived() && $user->partnerMay($project, PartnerPermission::AcceptAgreement);
    }

    /**
     * Archive a finished well: whoever runs projects. The record is then
     * locked for everyone, which is why every method above that changes
     * something also asks whether the well is archived.
     */
    public function archive(User $user, Project $project): bool
    {
        return $user->role->managesProjects()
            && ! $project->isArchived()
            && $project->status->isTerminal();
    }

    /** Reopen an archived well: the roles named in config/wms.php. */
    public function reopenArchive(User $user, Project $project): bool
    {
        return $project->isArchived() && ReopenArchivedProject::mayReopen($user);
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

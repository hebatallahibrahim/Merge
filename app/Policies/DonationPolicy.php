<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Donation\Models\Donation;
use App\Enums\UserRole;
use App\Models\User;

/**
 * Gifts are recorded and split into projects by whoever runs projects.
 *
 * Everyone with an account can read. Bulk delete is kept to
 * Administrators because it removes many records in one click.
 */
class DonationPolicy
{
    public function viewAny(User $user): bool
    {
        // A partner sees its own wells and nothing of the charity's set-up.
        return ! $user->isPartner();
    }

    public function view(User $user, Donation $donation): bool
    {
        // A partner sees its own wells and nothing of the charity's set-up.
        return ! $user->isPartner();
    }

    public function create(User $user): bool
    {
        return $user->role->managesProjects();
    }

    public function update(User $user, Donation $donation): bool
    {
        return $user->role->managesProjects();
    }

    public function delete(User $user, Donation $donation): bool
    {
        return $user->role->managesProjects();
    }

    public function deleteAny(User $user): bool
    {
        return $user->role === UserRole::Administrator;
    }

    /**
     * Email the donor, log a note, and keep the donor's contact details and
     * communication status up to date (Donor Care, 28 November 2026).
     * Finance reads the gift but does not write to donors.
     */
    public function contactDonor(User $user, Donation $donation): bool
    {
        return $user->role?->contactsDonors() ?? false;
    }
}

<?php

declare(strict_types=1);

namespace App\Crs\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Crs\Models\DonationCategory;
use Illuminate\Auth\Access\HandlesAuthorization;

class DonationCategoryPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:DonationCategory');
    }

    public function view(AuthUser $authUser, DonationCategory $donationCategory): bool
    {
        return $authUser->can('View:DonationCategory');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:DonationCategory');
    }

    public function update(AuthUser $authUser, DonationCategory $donationCategory): bool
    {
        return $authUser->can('Update:DonationCategory');
    }

    public function delete(AuthUser $authUser, DonationCategory $donationCategory): bool
    {
        return $authUser->can('Delete:DonationCategory');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:DonationCategory');
    }

    public function restore(AuthUser $authUser, DonationCategory $donationCategory): bool
    {
        return $authUser->can('Restore:DonationCategory');
    }

    public function forceDelete(AuthUser $authUser, DonationCategory $donationCategory): bool
    {
        return $authUser->can('ForceDelete:DonationCategory');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:DonationCategory');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:DonationCategory');
    }

    public function replicate(AuthUser $authUser, DonationCategory $donationCategory): bool
    {
        return $authUser->can('Replicate:DonationCategory');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:DonationCategory');
    }

}
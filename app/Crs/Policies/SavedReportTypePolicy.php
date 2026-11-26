<?php

declare(strict_types=1);

namespace App\Crs\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Crs\Models\SavedReportType;
use Illuminate\Auth\Access\HandlesAuthorization;

class SavedReportTypePolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:SavedReportType');
    }

    public function view(AuthUser $authUser, SavedReportType $savedReportType): bool
    {
        return $authUser->can('View:SavedReportType');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:SavedReportType');
    }

    public function update(AuthUser $authUser, SavedReportType $savedReportType): bool
    {
        // First, verify base permission from Filament Shield
        if (!$authUser->can('Update:SavedReportType')) {
            return false;
        }

        // Super admins can edit anything
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        // Regular users can only edit their own private reports
        return $savedReportType->user_id === $authUser->id && !$savedReportType->is_global;
    }

    public function delete(AuthUser $authUser, SavedReportType $savedReportType): bool
    {
        // First, verify base permission from Filament Shield
        if (!$authUser->can('Delete:SavedReportType')) {
            return false;
        }

        // Super admins can delete anything
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        // Regular users can only delete their own private reports
        return $savedReportType->user_id === $authUser->id && !$savedReportType->is_global;
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:SavedReportType');
    }

    public function restore(AuthUser $authUser, SavedReportType $savedReportType): bool
    {
        return $authUser->can('Restore:SavedReportType');
    }

    public function forceDelete(AuthUser $authUser, SavedReportType $savedReportType): bool
    {
        return $authUser->can('ForceDelete:SavedReportType');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:SavedReportType');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:SavedReportType');
    }

    public function replicate(AuthUser $authUser, SavedReportType $savedReportType): bool
    {
        return $authUser->can('Replicate:SavedReportType');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:SavedReportType');
    }

}
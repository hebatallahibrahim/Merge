<?php

declare(strict_types=1);

namespace App\Crs\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Crs\Models\ReportHistory;
use Illuminate\Auth\Access\HandlesAuthorization;

class ReportHistoryPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:ReportHistory');
    }

    public function view(AuthUser $authUser, ReportHistory $reportHistory): bool
    {
        return $authUser->can('View:ReportHistory');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:ReportHistory');
    }

    public function update(AuthUser $authUser, ReportHistory $reportHistory): bool
    {
        return $authUser->can('Update:ReportHistory');
    }

    public function delete(AuthUser $authUser, ReportHistory $reportHistory): bool
    {
        return $authUser->can('Delete:ReportHistory');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:ReportHistory');
    }

    public function restore(AuthUser $authUser, ReportHistory $reportHistory): bool
    {
        return $authUser->can('Restore:ReportHistory');
    }

    public function forceDelete(AuthUser $authUser, ReportHistory $reportHistory): bool
    {
        return $authUser->can('ForceDelete:ReportHistory');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:ReportHistory');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:ReportHistory');
    }

    public function replicate(AuthUser $authUser, ReportHistory $reportHistory): bool
    {
        return $authUser->can('Replicate:ReportHistory');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:ReportHistory');
    }

}
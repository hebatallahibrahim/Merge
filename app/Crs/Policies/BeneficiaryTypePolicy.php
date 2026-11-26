<?php

declare(strict_types=1);

namespace App\Crs\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Crs\Models\BeneficiaryType;
use Illuminate\Auth\Access\HandlesAuthorization;

class BeneficiaryTypePolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:BeneficiaryType');
    }

    public function view(AuthUser $authUser, BeneficiaryType $beneficiaryType): bool
    {
        return $authUser->can('View:BeneficiaryType');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:BeneficiaryType');
    }

    public function update(AuthUser $authUser, BeneficiaryType $beneficiaryType): bool
    {
        return $authUser->can('Update:BeneficiaryType');
    }

    public function delete(AuthUser $authUser, BeneficiaryType $beneficiaryType): bool
    {
        return $authUser->can('Delete:BeneficiaryType');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:BeneficiaryType');
    }

    public function restore(AuthUser $authUser, BeneficiaryType $beneficiaryType): bool
    {
        return $authUser->can('Restore:BeneficiaryType');
    }

    public function forceDelete(AuthUser $authUser, BeneficiaryType $beneficiaryType): bool
    {
        return $authUser->can('ForceDelete:BeneficiaryType');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:BeneficiaryType');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:BeneficiaryType');
    }

    public function replicate(AuthUser $authUser, BeneficiaryType $beneficiaryType): bool
    {
        return $authUser->can('Replicate:BeneficiaryType');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:BeneficiaryType');
    }

}
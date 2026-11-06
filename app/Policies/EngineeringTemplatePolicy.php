<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Engineering\Models\EngineeringTemplate;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Enums\UserRole;
use App\Models\User;

/**
 * Which stages a kind of well goes through. A template can leave an approval
 * gate out, which is the same as waiving it, so only those who sign
 * engineering off change templates.
 *
 * Everyone with an account can read. Bulk delete is kept to
 * Administrators because it removes many records in one click.
 */
class EngineeringTemplatePolicy
{
    public function viewAny(User $user): bool
    {
        // A partner sees its own wells and nothing of the charity's set-up.
        return ! $user->isPartner();
    }

    public function view(User $user, EngineeringTemplate $template): bool
    {
        // A partner sees its own wells and nothing of the charity's set-up.
        return ! $user->isPartner();
    }

    public function create(User $user): bool
    {
        return $user->role->approvesEngineering();
    }

    public function update(User $user, EngineeringTemplate $template): bool
    {
        return $user->role->approvesEngineering();
    }

    /**
     * Not while any project follows it: its stages would lose their list
     * of what to hand in, and evidence already handed in would stop
     * counting. Switch it off ("In use") instead.
     */
    public function delete(User $user, EngineeringTemplate $template): bool
    {
        return $user->role->approvesEngineering()
            && ! $template->projects()->exists()
            && ! ProjectEngineeringStage::where('engineering_template_id', $template->getKey())->exists();
    }

    public function deleteAny(User $user): bool
    {
        return $user->role === UserRole::Administrator;
    }
}

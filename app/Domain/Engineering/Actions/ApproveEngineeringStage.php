<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Actions;

use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Signs off an engineering stage.
 *
 * Two rules. A stage cannot be approved while its required deliverables
 * are outstanding — that is what makes the checklist meaningful rather
 * than decorative. And approval gates can only be signed by a role
 * mapped to that gate.
 *
 * The gate-to-role mapping in config/wms.php is provisional: the client
 * has not yet assigned approval authority, so it follows how the
 * documents describe the work.
 */
final class ApproveEngineeringStage
{
    public function handle(
        ProjectEngineeringStage $stage,
        ?string $note = null,
        ?User $approver = null,
    ): ProjectEngineeringStage {
        $approver ??= Auth::user();

        // The screen hides Approve on a stage already signed or waived, but
        // a page left open still offers it: approving again would rewrite
        // who signed and when, or turn a waived gate into an approved one.
        if ($stage->isSettled()) {
            throw InvalidProjectTransition::stageSettled($stage->stage->label());
        }

        if ($stage->is_approval_gate && ! $this->mayApprove($stage, $approver)) {
            throw InvalidProjectTransition::notAuthorisedForGate($stage->stage->label());
        }

        $missing = $stage->missingDeliverables();

        if ($missing !== []) {
            throw InvalidProjectTransition::deliverablesOutstanding($stage->stage->label(), $missing);
        }

        DB::transaction(function () use ($stage, $approver, $note) {
            // Signing off the stage is the review of what was handed in,
            // so everything still awaiting review is accepted with it.
            $stage->submissions()->whereNull('reviewed_at')->update([
                'is_accepted' => true,
                'reviewed_by' => $approver?->getKey(),
                'reviewed_at' => now(),
            ]);

            $stage->forceFill([
                'status' => ProjectEngineeringStage::APPROVED,
                'approved_by' => $approver?->getKey(),
                'approved_at' => now(),
                'completed_at' => now(),
                'note' => $note,
            ])->save();
        });

        return $stage->refresh();
    }

    public function mayApprove(ProjectEngineeringStage $stage, ?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->role === UserRole::Administrator) {
            return true;
        }

        // Who signs each gate is ticked per person on the Staff screen
        // (29 November 2026), starting from the role's old mapping.
        $permission = StaffPermission::forGate($stage->stage);

        // A gate with no tick of its own is left open rather than locked,
        // so an unconfigured gate does not silently block delivery.
        if ($permission === null) {
            return true;
        }

        return $user->hasStaffPermission($permission);
    }
}

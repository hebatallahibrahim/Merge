<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Actions;

use App\Domain\Engineering\Models\TechnicalChange;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Support\ProjectTimeline;
use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Approves or rejects a change request.
 *
 * Who may decide depends on the change's type (config/wms.php,
 * change_approvers). An approved change with a cost impact moves the
 * well's approved budget, and one with a schedule impact moves the
 * current stage's target date; the values it replaced are kept on the
 * change as its baseline, as the template asks ("keep original baseline
 * and approved changes; never silently overwrite"). A site, type or partner
 * change is applied to the record by an Administrator afterwards, since
 * those fields are locked once the well is contracted; that edit is logged
 * too (project_field_changes). Nobody decides a request they raised.
 */
final readonly class DecideChangeRequest
{
    public function handle(TechnicalChange $change, User $user, bool $approve, ?string $note = null): TechnicalChange
    {
        if ($change->status !== TechnicalChange::PENDING) {
            throw InvalidProjectTransition::changeAlreadyDecided($change->reference ?? 'This change');
        }

        if ($change->project->isArchived()) {
            throw InvalidProjectTransition::projectArchived();
        }

        if (! self::mayDecide($change, $user)) {
            throw InvalidProjectTransition::notAuthorisedForChange($change->typeLabel());
        }

        $note = filled($note) ? trim($note) : null;

        if (! $approve && $note === null) {
            throw InvalidProjectTransition::resolutionRequired();
        }

        DB::transaction(function () use ($change, $user, $approve, $note) {
            $baseline = null;

            if ($approve) {
                $baseline = $this->apply($change);
            }

            $change->forceFill([
                'status' => $approve ? TechnicalChange::APPROVED : TechnicalChange::REJECTED,
                'approved_by' => $user->getKey(),
                'approved_at' => now(),
                'decision_note' => $note,
                'baseline' => $baseline,
            ])->save();
        });

        return $change->refresh();
    }

    public static function mayDecide(TechnicalChange $change, ?User $user): bool
    {
        $role = $user?->role;

        // A request is never decided by whoever raised it.
        if ($role === null || ($change->requested_by !== null && (int) $change->requested_by === (int) $user->getKey())) {
            return false;
        }

        // Who decides each kind of change is ticked per person on the Staff
        // screen (29 November 2026), starting from the role's old mapping.
        return $role === UserRole::Administrator
            || $user->hasStaffPermission(StaffPermission::forChange($change->change_type));
    }

    /**
     * Applies what the change moves, and returns what it replaced.
     *
     * @return array<string, mixed>|null
     */
    private function apply(TechnicalChange $change): ?array
    {
        $project = $change->project;
        $baseline = [];
        $updates = [];

        if ($change->cost_impact !== null && (float) $change->cost_impact !== 0.0 && $project->approved_budget !== null) {
            $baseline['approved_budget'] = (float) $project->approved_budget;
            $updates['approved_budget'] = round((float) $project->approved_budget + (float) $change->cost_impact, 2);
        }

        if ($change->schedule_impact_days !== null && $change->schedule_impact_days !== 0
            && ($target = ProjectTimeline::targetDate($project)) !== null) {
            $baseline['stage_target_date'] = $target->toDateString();
            $updates['stage_target_date'] = $target->copy()->addDays($change->schedule_impact_days)->toDateString();
        }

        if ($updates !== []) {
            $project->forceFill($updates)->save();
        }

        return $baseline === [] ? null : $baseline;
    }
}

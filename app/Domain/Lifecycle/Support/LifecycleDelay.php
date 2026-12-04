<?php

declare(strict_types=1);

namespace App\Domain\Lifecycle\Support;

use App\Domain\Project\Models\Project;
use Illuminate\Database\Eloquent\Builder;

/**
 * Whether a well has been at its current lifecycle step for longer than
 * that step's target (config wms.lifecycle_target_days, step key => days).
 *
 * The client has not set the targets yet; a step with no target is never
 * shown as delayed, and its time at the step is still recorded for the
 * reports.
 */
final class LifecycleDelay
{
    /** @return array<string, int> */
    public static function targets(): array
    {
        return array_filter((array) config('wms.lifecycle_target_days', []), fn ($d) => is_numeric($d) && (int) $d > 0);
    }

    public static function isDelayed(?Project $project): bool
    {
        if ($project === null || $project->lifecycle_since === null) {
            return false;
        }

        $days = self::targets()[$project->lifecycle_step] ?? null;

        return $days !== null
            && ! (StepStatus::tryFrom((string) $project->lifecycle_step_status)?->isSettled() ?? false)
            && $project->lifecycle_since->lt(now()->subDays((int) $days));
    }

    /** @param  Builder<Project>  $query */
    public static function constrain(Builder $query): Builder
    {
        $targets = self::targets();

        if ($targets === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->whereNotIn('lifecycle_step_status', [StepStatus::Completed->value, StepStatus::NotApplicable->value, StepStatus::NotRecorded->value])
            ->where(function (Builder $q) use ($targets): void {
                foreach ($targets as $step => $days) {
                    $q->orWhere(fn (Builder $one) => $one->where('lifecycle_step', $step)->where('lifecycle_since', '<', now()->subDays((int) $days)));
                }
            });
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Project\Support;

use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\StageDuration;
use Illuminate\Support\Carbon;

/**
 * Target dates for a well's current stage, and whether it is late
 * (the client's workbook of 19 November 2026, "Timeline & overdue
 * escalation": target and actual date per phase, due-soon and overdue
 * alerts, timelines configurable by country and well type).
 *
 * The actual date a stage began is already on the stage history. The
 * target is that date plus the stage's duration, unless someone set a
 * target for this well by hand.
 */
final class ProjectTimeline
{
    /** When the well entered the stage it is at now. */
    public static function stageStartedAt(Project $project): ?Carbon
    {
        $stage = $project->status::getMorphClass();

        $entered = $project->statusHistory()
            ->where('to_status', $stage)
            ->latest('changed_at')
            ->value('changed_at');

        return $entered !== null ? Carbon::parse($entered) : $project->created_at?->copy();
    }

    /** How many days this stage should take for this well, or null if none is set. */
    public static function durationFor(Project $project): ?int
    {
        $rows = StageDuration::where('stage', $project->status::getMorphClass())
            ->where(fn ($q) => $q->whereNull('country_id')->orWhere('country_id', $project->country_id))
            ->where(fn ($q) => $q->whereNull('well_type_id')->orWhere('well_type_id', $project->well_type_id))
            ->get();

        // Country and type together, then either one, then the general row.
        return $rows->sortByDesc(fn (StageDuration $d): int => ($d->country_id !== null ? 2 : 0) + ($d->well_type_id !== null ? 1 : 0))
            ->first()?->days;
    }

    /** The current stage's target date: set by hand, or worked out. */
    public static function targetDate(Project $project): ?Carbon
    {
        if ($project->status->isTerminal()) {
            return null;
        }

        if ($project->stage_target_date !== null) {
            return $project->stage_target_date->copy();
        }

        $days = self::durationFor($project);
        $started = self::stageStartedAt($project);

        return $days !== null && $started !== null ? $started->copy()->startOfDay()->addDays($days) : null;
    }

    public static function isOverdue(Project $project): bool
    {
        return ($target = self::targetDate($project)) !== null && $target->isBefore(today());
    }

    /** Due within the warning window (config wms.due_soon_days) and not yet late. */
    public static function isDueSoon(Project $project): bool
    {
        $target = self::targetDate($project);

        return $target !== null
            && ! $target->isBefore(today())
            && $target->lte(today()->addDays((int) config('wms.due_soon_days', 7)));
    }

    /** The well's named next action has passed its date. */
    public static function nextActionOverdue(Project $project): bool
    {
        return filled($project->next_action)
            && $project->next_action_due !== null
            && $project->next_action_due->isBefore(today());
    }
}

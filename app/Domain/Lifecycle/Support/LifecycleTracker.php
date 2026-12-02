<?php

declare(strict_types=1);

namespace App\Domain\Lifecycle\Support;

use App\Domain\Engineering\Models\TechnicalChange;
use App\Domain\Lifecycle\Models\ProjectLifecycleEvent;
use App\Domain\Lifecycle\Models\ProjectLifecycleStep;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\ProjectIssue;
use App\Domain\Project\States\Cancelled;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Keeps a well's lifecycle in step with what the system records (the
 * client's Unified Program Lifecycle Structure, 1 December 2026).
 *
 * Every step is judged from the facts (or, for a manual step, its tick);
 * the well's position is the first step that holds it and is not yet
 * done; and every change of a step's status or of the position is
 * written to the history with when and who.
 *
 * Steps in a phase the well has already gone past, with nothing recorded
 * for them, show as Not recorded: the well went on without the system
 * knowing, and that is said rather than claimed as done.
 */
final class LifecycleTracker
{
    /**
     * @param  bool  $backfill  The first pass over wells that existed before tracking: no
     *                          step gets a made-up start or completion time, and no history
     *                          row is written for what was already true.
     */
    public function sync(Project $project, ?User $by = null, bool $backfill = false): void
    {
        $project = Project::query()->whereKey($project->getKey())->first();

        if ($project === null) {
            return;
        }

        $by ??= auth()->user();
        $now = now();

        DB::transaction(function () use ($project, $by, $now, $backfill): void {
            $facts = ProjectFacts::of($project);
            $rows = $project->lifecycleSteps()->get()->keyBy('step');
            $floor = self::floor($facts->stageOrder);

            // 1. Each step's own status.
            $statuses = [];
            foreach (WaterWellSteps::all() as $def) {
                $raw = $def->isManual()
                    ? ($rows->get($def->key)?->ticked_at !== null ? StepStatus::Completed : null)
                    : ($def->rule)($facts);

                // A phase the well has gone past cannot hold it: what was left
                // unfinished there was passed without the system knowing.
                // Once closed, the closure steps are behind the well too.
                $passed = $def->phase()->order() < $floor->order()
                    || ($facts->stageOrder >= 7 && $def->phase() === LifecyclePhase::Closed);

                $statuses[$def->key] = match (true) {
                    $raw !== null && ($raw->isSettled() || ! $passed) => $raw,
                    $passed => StepStatus::NotRecorded,
                    default => StepStatus::Pending,
                };
            }

            // 2. Where the well stands.
            $current = $this->position($facts, $statuses);
            $note = null;

            if ($project->status instanceof Cancelled) {
                // The well stops where it was; nothing more will happen to it.
                $note = 'Cancelled: the well stopped here.';
            } elseif (! $statuses[$current->key]->isSettled()) {
                if ($facts->hold !== null) {
                    $statuses[$current->key] = StepStatus::OnHold;
                    $note = 'Held: '.(ProjectIssue::CATEGORIES[$facts->hold->category] ?? $facts->hold->category).' ('.$facts->hold->reference.')';
                } elseif ($statuses[$current->key] === StepStatus::Returned) {
                    $note = 'Returned: an engineering stage was rejected and must be redone.';
                } elseif ($facts->openChange !== null) {
                    $note = 'Change request pending: '.(TechnicalChange::TYPES[$facts->openChange->change_type] ?? $facts->openChange->change_type);
                }
            }

            // 3. Write the steps and their history.
            foreach (WaterWellSteps::all() as $i => $def) {
                $status = $statuses[$def->key];
                $row = $rows->get($def->key) ?? new ProjectLifecycleStep(['project_id' => $project->getKey(), 'step' => $def->key]);
                $isNew = ! $row->exists;
                $before = $row->status;

                $row->fill([
                    'sub_phase' => $def->subPhase,
                    'phase' => $def->phase(),
                    'sequence' => $i + 1,
                    'status' => $status,
                    'note' => $def->key === $current->key ? $note : null,
                ]);

                if ($isNew || $before !== $status) {
                    $row->status_changed_at = $backfill ? null : $now;

                    if (! $backfill) {
                        if ($row->started_at === null && $status !== StepStatus::Pending && $status !== StepStatus::NotApplicable && $status !== StepStatus::NotRecorded) {
                            $row->started_at = $now;
                        }

                        if ($status === StepStatus::Completed) {
                            $row->completed_at = $now;
                            $row->completed_by = $by?->getKey();
                        }
                    }

                    if ($status !== StepStatus::Completed) {
                        $row->completed_at = null;
                        $row->completed_by = null;
                    }

                    if (! $isNew && ! $backfill) {
                        $this->log($project, ProjectLifecycleEvent::KIND_STEP, $def->key, $before?->value, $status->value, $row->note, $by, $now);
                    }
                }

                if ($def->key === $current->key && $row->started_at === null && ! $backfill && ! $status->isSettled()) {
                    $row->started_at = $now;
                }

                if ($row->isDirty()) {
                    $row->save();
                }
            }

            // 4. The position, on the project, for lists and reports.
            $moved = $project->lifecycle_step !== $current->key;

            if ($moved) {
                $this->log($project, ProjectLifecycleEvent::KIND_POSITION, $current->key, $project->lifecycle_step, $current->key, null, $by, $now);
            }

            DB::table('projects')->where('id', $project->getKey())->update([
                'lifecycle_phase' => $current->phase()->value,
                'lifecycle_sub_phase' => $current->subPhase->value,
                'lifecycle_step' => $current->key,
                'lifecycle_step_status' => $statuses[$current->key]->value,
                'lifecycle_since' => match (true) {
                    ! $moved && $project->lifecycle_since !== null => $project->lifecycle_since,
                    $backfill => $this->lastStageChange($project),
                    default => $now,
                },
            ]);
        });
    }

    /**
     * The first step that holds the well and is not done. After closure:
     * archived wells sit in Archived; wells with post-handover visits still
     * to make sit in Post-Handover Follow-Up; otherwise Closed is the end.
     *
     * @param  array<string, StepStatus>  $statuses
     */
    private function position(ProjectFacts $facts, array $statuses): LifecycleStep
    {
        $steps = WaterWellSteps::all();
        $find = fn (string $key) => WaterWellSteps::find($key);

        if ($facts->project->archived_at !== null) {
            return $find('ww_archive_audit');
        }

        foreach ($steps as $step) {
            if ($step->tracking || $step->phase()->order() > LifecyclePhase::Closed->order()) {
                continue;
            }

            if (! $statuses[$step->key]->isSettled()) {
                return $step;
            }
        }

        $visitsDue = $facts->followUps->contains(fn ($v) => $v->visited_on === null);

        if ($visitsDue) {
            foreach ($steps as $step) {
                if ($step->subPhase === LifecycleSubPhase::SustainabilityFollowUp && ! $statuses[$step->key]->isSettled()) {
                    return $step;
                }
            }

            return $find('ww_operational_follow_up');
        }

        return $find('ww_closure_approval');
    }

    /** The phase the well's stage places it in at the least. */
    private static function floor(int $stageOrder): LifecyclePhase
    {
        return match (true) {
            $stageOrder >= 7 => LifecyclePhase::Closed,
            $stageOrder >= 6 => LifecyclePhase::Completed,
            $stageOrder >= 4 => LifecyclePhase::Ongoing,
            $stageOrder >= 2 => LifecyclePhase::Planning,
            default => LifecyclePhase::PreApproval,
        };
    }

    /** For wells tracked late: the time spent at the current position counts from their last stage change. */
    private function lastStageChange(Project $project): Carbon
    {
        $at = $project->statusHistory()->max('changed_at');

        return $at !== null ? Carbon::parse($at) : ($project->created_at ?? now());
    }

    private function log(Project $project, string $kind, ?string $step, ?string $from, string $to, ?string $note, ?User $by, Carbon $at): void
    {
        ProjectLifecycleEvent::create([
            'project_id' => $project->getKey(),
            'kind' => $kind,
            'step' => $step,
            'from_value' => $from,
            'to_value' => $to,
            'note' => $note,
            'user_id' => $by?->getKey(),
            'occurred_at' => $at,
        ]);
    }
}

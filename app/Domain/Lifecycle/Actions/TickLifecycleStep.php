<?php

declare(strict_types=1);

namespace App\Domain\Lifecycle\Actions;

use App\Domain\Lifecycle\Exceptions\LifecycleRefused;
use App\Domain\Lifecycle\Models\ProjectLifecycleStep;
use App\Domain\Lifecycle\Support\LifecycleTracker;
use App\Domain\Lifecycle\Support\WaterWellSteps;
use App\Domain\Project\Models\Project;
use App\Models\User;

/**
 * Ticks (or unticks) a manual lifecycle step: one the system has nothing
 * to read from, such as "Initial Project Approval", so the role
 * responsible marks it done. Who and when are kept on the step and in
 * the history, and the well's position moves on at once.
 */
final readonly class TickLifecycleStep
{
    public function __construct(private LifecycleTracker $tracker) {}

    public function handle(Project $project, string $stepKey, User $user, bool $done = true): void
    {
        $step = WaterWellSteps::find($stepKey);

        if ($step === null || ! $step->isManual()) {
            throw LifecycleRefused::notManual();
        }

        if (! $step->mayTick($user->role)) {
            throw LifecycleRefused::notAuthorised($step->manualRole);
        }

        if ($project->isArchived()) {
            throw LifecycleRefused::archived();
        }

        ProjectLifecycleStep::query()->updateOrCreate(
            ['project_id' => $project->getKey(), 'step' => $stepKey],
            [
                'sub_phase' => $step->subPhase,
                'phase' => $step->phase(),
                'sequence' => array_search($step, WaterWellSteps::all(), true) + 1,
                'ticked_at' => $done ? now() : null,
                'ticked_by' => $done ? $user->getKey() : null,
            ],
        );

        $this->tracker->sync($project, $user);
    }
}

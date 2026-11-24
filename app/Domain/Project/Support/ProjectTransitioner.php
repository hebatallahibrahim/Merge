<?php

declare(strict_types=1);

namespace App\Domain\Project\Support;

use App\Domain\Project\Events\ProjectStageAdvanced;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\Project;
use App\Domain\Project\States\Cancelled;
use App\Domain\Project\States\ProjectState;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\ModelStates\Exceptions\TransitionNotFound;

/**
 * The one place a project's stage actually changes.
 *
 * Actions describe what happened in business terms and delegate the
 * mechanics here, so the audit trail can never be bypassed: the stage
 * change and its history row are written in the same transaction.
 */
final class ProjectTransitioner
{
    /**
     * @param  class-string<ProjectState>  $target
     * @param  callable(Project): void|null  $sideEffects  Runs inside the transaction.
     * @param  bool  $announce  False only where the move is part of something already
     *                          announced (a gift opening its wells already placed), so
     *                          the team and the CRM do not hear of it twice.
     */
    public function transition(
        Project $project,
        string $target,
        ?string $note = null,
        ?callable $sideEffects = null,
        bool $announce = true,
    ): Project {
        $from = $project->status;

        // Checked before the side effects run, so a refused move never
        // half-writes a contract or a cancellation reason first.
        if (! $from->canTransitionTo($target)) {
            throw $this->refusal($project, $target);
        }

        // A blocker on the issues register holds the well (the client's
        // "On Hold: cannot proceed unless approved exception"). Cancelling
        // is never held: stopping a well is how some blockers end.
        if ($target !== Cancelled::class && ($holds = IssueRegister::holds($project))->isNotEmpty()) {
            throw InvalidProjectTransition::projectOnHold(IssueRegister::references($holds));
        }

        try {
            DB::transaction(function () use ($project, $target, $note, $sideEffects, $from) {
                // Read again under a lock: two people acting on the same
                // well at once (one cancels, one starts drilling) each hold
                // the stage as it was, and the second would undo the first.
                $stored = Project::whereKey($project->getKey())->lockForUpdate()->first();

                if ($stored !== null && $stored->status::getMorphClass() !== $from::getMorphClass()) {
                    throw InvalidProjectTransition::notAllowed(
                        $stored->status->label(),
                        (new $target($project))->label(),
                    );
                }

                if ($sideEffects !== null) {
                    $sideEffects($project);
                }

                // Throws if the transition is not declared in ProjectState::config().
                $project->status->transitionTo($target);

                // A target set by hand belongs to the stage it was set for;
                // the new stage takes its own from the stage durations.
                if ($project->stage_target_date !== null) {
                    $project->forceFill(['stage_target_date' => null])->save();
                }

                $project->statusHistory()->create([
                    'from_status' => $from::getMorphClass(),
                    'to_status' => $target::getMorphClass(),
                    'changed_by' => Auth::id(),
                    'note' => $note,
                    'changed_at' => now(),
                ]);
            });
        } catch (TransitionNotFound) {
            // The team sees this message on screen; Spatie's names the
            // state classes and its config method instead of the stages.
            throw $this->refusal($project, $target);
        }

        $project->refresh();

        if ($announce) {
            ProjectStageAdvanced::dispatch($project, $from, $project->status);
        }

        return $project;
    }

    /** @param  class-string<ProjectState>  $target */
    private function refusal(Project $project, string $target): InvalidProjectTransition
    {
        return InvalidProjectTransition::notAllowed(
            $project->status->label(),
            (new $target($project))->label(),
        );
    }
}

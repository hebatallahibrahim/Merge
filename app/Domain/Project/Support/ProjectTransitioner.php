<?php

declare(strict_types=1);

namespace App\Domain\Project\Support;

use App\Domain\Project\Events\ProjectStageAdvanced;
use App\Domain\Project\Models\Project;
use App\Domain\Project\States\ProjectState;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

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
     */
    public function transition(
        Project $project,
        string $target,
        ?string $note = null,
        ?callable $sideEffects = null,
    ): Project {
        $from = $project->status;

        DB::transaction(function () use ($project, $target, $note, $sideEffects, $from) {
            if ($sideEffects !== null) {
                $sideEffects($project);
            }

            // Throws if the transition is not declared in ProjectState::config().
            $project->status->transitionTo($target);

            $project->statusHistory()->create([
                'from_status' => $from::getMorphClass(),
                'to_status' => $target::getMorphClass(),
                'changed_by' => Auth::id(),
                'note' => $note,
                'changed_at' => now(),
            ]);
        });

        $project->refresh();

        ProjectStageAdvanced::dispatch($project, $from, $project->status);

        return $project;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Project\Actions;

use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\Project;
use App\Domain\Project\States\Closed;
use App\Domain\Project\Support\ProjectTimeline;
use App\Domain\Project\Support\ProjectTransitioner;
use App\Domain\Report\Actions\ScheduleProjectReports;

/**
 * Closes a delivered project.
 *
 * Technical acceptance and handover are decided outside the system, so
 * nothing here judges whether they were done properly. But a project
 * cannot close while either is unrecorded — that is a guard against
 * someone forgetting to note it, not a review of the work.
 */
final readonly class CloseProject
{
    public function __construct(
        private ProjectTransitioner $transitioner,
        private ScheduleFollowUps $followUps,
        private ScheduleProjectReports $reports,
    ) {}

    public function handle(Project $project, ?string $note = null): Project
    {
        $unrecorded = $project->engineeringStages()
            ->where('is_recorded_outcome', true)
            ->get()
            ->filter(fn ($stage) => $stage->blocksClosure())
            ->map(fn ($stage) => $stage->stage->label());

        if ($unrecorded->isNotEmpty()) {
            throw InvalidProjectTransition::outcomesUnrecorded($unrecorded->implode(' and '));
        }

        // Judged against the target as it stands now, before the stage moves.
        $target = ProjectTimeline::targetDate($project);

        $closed = $this->transitioner->transition(
            project: $project,
            target: Closed::class,
            note: $note,
            // Reports and the "finished since" line read closed_at, as they
            // do for a cancelled project. completed_at is kept if the works
            // were dated earlier (for example from an import).
            sideEffects: fn (Project $project) => $project->forceFill([
                'closed_at' => now()->toDateString(),
                'completed_at' => $project->completed_at ?? now()->toDateString(),
                'closed_on_time' => $target === null ? null : ! today()->isAfter($target),
            ])->save(),
        );

        // The post-handover visits start counting from here.
        $this->followUps->handle($closed);
        $this->reports->handle($closed);

        return $closed;
    }
}

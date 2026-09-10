<?php

declare(strict_types=1);

namespace App\Domain\Project\Actions;

use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\Project;
use App\Domain\Project\States\Closed;
use App\Domain\Project\Support\ProjectTransitioner;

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
    public function __construct(private ProjectTransitioner $transitioner)
    {
    }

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

        return $this->transitioner->transition($project, Closed::class, $note);
    }
}

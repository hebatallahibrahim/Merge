<?php

declare(strict_types=1);

namespace App\Domain\Project\Actions;

use App\Domain\Project\Models\Project;
use App\Domain\Project\States\ProjectState;
use App\Domain\Project\Support\ProjectTransitioner;

/**
 * For stage moves that carry no data of their own.
 *
 * Stages that capture data or create obligations have their own Action.
 * The state machine still rejects anything not declared in its config,
 * so this cannot be used to skip stages.
 *
 * @see AssignCountry, SignContract, StartExecution, CancelProject
 */
final readonly class AdvanceProjectStage
{
    public function __construct(private ProjectTransitioner $transitioner)
    {
    }

    /** @param class-string<ProjectState> $target */
    public function handle(Project $project, string $target, ?string $note = null): Project
    {
        return $this->transitioner->transition($project, $target, $note);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Project\Actions;

use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\Project;
use App\Domain\Project\States\Construction;
use App\Domain\Project\States\Drilling;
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
    public function __construct(private ProjectTransitioner $transitioner) {}

    /** @param class-string<ProjectState> $target */
    public function handle(Project $project, string $target, ?string $note = null): Project
    {
        // The post-drilling review decides whether the well is worth
        // building on, so construction waits for it. Only on the way
        // forward: a send-back from inauguration is a correction, and a
        // well brought in from earlier records never had its gates kept
        // here, so holding it would strand it in drilling.
        if ($target === Construction::class
            && $project->status instanceof Drilling
            && ! $project->isHistorical()) {
            $outstanding = $project->outstandingGates(EngineeringStage::gatesBeforeConstruction());

            if ($outstanding !== []) {
                throw InvalidProjectTransition::gatesOutstanding('Moving to construction', $outstanding);
            }
        }

        return $this->transitioner->transition($project, $target, $note);
    }
}

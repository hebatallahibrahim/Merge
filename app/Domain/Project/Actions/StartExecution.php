<?php

declare(strict_types=1);

namespace App\Domain\Project\Actions;

use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\Project;
use App\Domain\Project\States\Drilling;
use App\Domain\Project\Support\ProjectTransitioner;

/**
 * Moves a contracted project into execution.
 *
 * Held by the engineering approvals only. The client dropped the rule
 * that 70% of the contract be funded first (5 November 2026): funding is
 * still tracked and shown, but no longer stops drilling.
 */
final readonly class StartExecution
{
    public function __construct(private ProjectTransitioner $transitioner) {}

    public function handle(Project $project, ?string $note = null): Project
    {
        // Feasibility and permits only. The post-drilling review cannot
        // happen before there is a well, so it holds construction instead.
        $outstanding = $project->outstandingGates(EngineeringStage::gatesBeforeDrilling());

        if ($outstanding !== []) {
            throw InvalidProjectTransition::gatesOutstanding('Starting execution', $outstanding);
        }

        return $this->transitioner->transition($project, Drilling::class, $note);
    }
}

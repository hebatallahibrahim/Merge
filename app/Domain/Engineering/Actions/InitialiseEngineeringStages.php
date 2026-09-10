<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Actions;

use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Engineering\Models\WellTypeStage;
use App\Domain\Project\Models\Project;

/**
 * Creates the engineering checklist for a new project.
 *
 * Every stage is created, and how it applies comes from the type matrix:
 * required, optional, or not applicable. Nothing is omitted, so a stage
 * that does not apply says so on the record rather than being absent
 * with no explanation.
 */
final class InitialiseEngineeringStages
{
    public function handle(Project $project): void
    {
        foreach (EngineeringStage::cases() as $stage) {
            $requirement = WellTypeStage::requirementFor($project->wellType, $stage);

            ProjectEngineeringStage::firstOrCreate([
                'project_id' => $project->getKey(),
                'stage' => $stage->value,
            ], [
                'sequence' => $stage->sequence(),
                'is_approval_gate' => $stage->isApprovalGate(),
                'is_recorded_outcome' => $stage->isRecordedOutcome(),
                'requirement' => $requirement,
                'status' => $requirement === WellTypeStage::NOT_APPLICABLE
                    ? ProjectEngineeringStage::NOT_APPLICABLE
                    : ProjectEngineeringStage::PENDING,
            ]);
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Actions;

use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Engineering\Models\TechnicalChange;
use App\Domain\Project\Models\Project;
use Illuminate\Support\Facades\Auth;

/**
 * Records a proposed deviation from the agreed specification.
 *
 * The contracted specification remains the reference. Where site
 * conditions, survey findings, drilling results or water testing differ
 * from what was expected, the change is written down with its technical
 * justification and waits for approval — the design is not simply
 * editable.
 */
final class RequestTechnicalChange
{
    public function handle(
        Project $project,
        string $originalSpecification,
        string $revisedSpecification,
        string $justification,
        ?ProjectEngineeringStage $stage = null,
        bool $isMajor = false,
    ): TechnicalChange {
        return TechnicalChange::create([
            'project_id' => $project->getKey(),
            'engineering_stage_id' => $stage?->getKey(),
            'original_specification' => $originalSpecification,
            'revised_specification' => $revisedSpecification,
            'technical_justification' => $justification,
            'is_major' => $isMajor,
            'status' => TechnicalChange::PENDING,
            'requested_by' => Auth::id(),
            'requested_at' => now(),
        ]);
    }
}

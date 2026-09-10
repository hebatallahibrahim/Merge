<?php

declare(strict_types=1);

namespace App\Domain\Project\Actions;

use App\Domain\Project\Models\Project;
use App\Domain\Project\States\Cancelled;
use App\Domain\Project\Support\ProjectTransitioner;

/**
 * Ends a project that cannot be delivered.
 *
 * The most common reason is a hydrogeological survey concluding that
 * drilling is not recommended — the gift has already been received, so
 * where the funds go is recorded rather than left implicit.
 */
final readonly class CancelProject
{
    public function __construct(private ProjectTransitioner $transitioner)
    {
    }

    public function handle(
        Project $project,
        string $reason,
        ?Project $reallocatedTo = null,
    ): Project {
        return $this->transitioner->transition(
            project: $project,
            target: Cancelled::class,
            note: $reason,
            sideEffects: function (Project $project) use ($reason, $reallocatedTo) {
                $project->forceFill([
                    'cancellation_reason' => $reason,
                    'reallocated_to_project_id' => $reallocatedTo?->getKey(),
                    'closed_at' => now(),
                ])->save();
            },
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Project\Actions;

use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\ProjectIssue;
use Illuminate\Support\Facades\Auth;

/**
 * Whoever fixed the issue says so, with what was done. It then waits for
 * someone to verify the fix (VerifyProjectIssue); a blocker keeps holding
 * the well until that happens.
 */
final readonly class ResolveProjectIssue
{
    public function handle(ProjectIssue $issue, ?string $resolution): ProjectIssue
    {
        if (! $issue->isUnresolved()) {
            throw InvalidProjectTransition::issueNotOpen($issue->reference);
        }

        if ($issue->project->isArchived()) {
            throw InvalidProjectTransition::projectArchived();
        }

        if (blank($resolution)) {
            throw InvalidProjectTransition::resolutionRequired();
        }

        $issue->forceFill([
            'status' => ProjectIssue::RESOLVED,
            'resolution' => trim($resolution),
            'resolved_by' => Auth::id(),
            'resolved_at' => now(),
        ])->save();

        return $issue;
    }
}

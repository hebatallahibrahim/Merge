<?php

declare(strict_types=1);

namespace App\Domain\Project\Actions;

use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\ProjectIssue;
use App\Domain\Project\Support\IssueRegister;
use App\Models\User;

/**
 * Confirms a resolved issue really is fixed, which closes it and, for a
 * blocker, releases the well ("verify resolution & resume" in the
 * client's workflow). Or finds it is not, which sends it back to be
 * worked with the reason added to its plan.
 */
final readonly class VerifyProjectIssue
{
    public function handle(ProjectIssue $issue, User $user, bool $fixed, ?string $note = null): ProjectIssue
    {
        if ($issue->status !== ProjectIssue::RESOLVED) {
            throw InvalidProjectTransition::issueNotResolved($issue->reference);
        }

        if ($issue->project->isArchived()) {
            throw InvalidProjectTransition::projectArchived();
        }

        if (! IssueRegister::mayVerify($user)) {
            throw InvalidProjectTransition::notAuthorisedForIssue($issue->reference);
        }

        if ($fixed) {
            $issue->forceFill([
                'status' => ProjectIssue::CLOSED,
                'verified_by' => $user->getKey(),
                'verified_at' => now(),
            ])->save();

            return $issue;
        }

        if (blank($note)) {
            throw InvalidProjectTransition::resolutionRequired();
        }

        // Not fixed: back to work, the earlier attempt kept in the plan.
        $issue->forceFill([
            'status' => ProjectIssue::IN_PROGRESS,
            'action_plan' => trim(($issue->action_plan ? $issue->action_plan."\n\n" : '')
                .'Not verified on '.now()->format('d M Y')." by {$user->name}: ".trim($note)
                .($issue->resolution ? " (resolution given: {$issue->resolution})" : '')),
            'resolution' => null,
            'resolved_by' => null,
            'resolved_at' => null,
        ])->save();

        return $issue;
    }
}

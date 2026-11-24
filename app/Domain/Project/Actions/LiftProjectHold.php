<?php

declare(strict_types=1);

namespace App\Domain\Project\Actions;

use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\ProjectIssue;
use App\Domain\Project\Support\IssueRegister;
use App\Models\User;

/**
 * Lets a well move on while a blocker is still open: the workbook's
 * "cannot proceed unless approved exception". The issue stays on the
 * register to be worked; only its hold is lifted, with who and why.
 */
final readonly class LiftProjectHold
{
    public function handle(ProjectIssue $issue, User $user, ?string $exception): ProjectIssue
    {
        if (! $issue->isHolding()) {
            throw InvalidProjectTransition::issueNotHolding($issue->reference);
        }

        if ($issue->project->isArchived()) {
            throw InvalidProjectTransition::projectArchived();
        }

        if (! IssueRegister::mayLiftHold($user)) {
            throw InvalidProjectTransition::notAuthorisedForIssue($issue->reference);
        }

        if (blank($exception)) {
            throw InvalidProjectTransition::holdExceptionRequired();
        }

        $issue->forceFill([
            'hold_exception' => trim($exception),
            'hold_lifted_by' => $user->getKey(),
            'hold_lifted_at' => now(),
        ])->save();

        return $issue;
    }
}

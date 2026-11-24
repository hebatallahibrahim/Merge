<?php

declare(strict_types=1);

namespace App\Domain\Project\Actions;

use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\ProjectIssue;
use App\Models\User;
use App\Notifications\TeamNotifier;
use Illuminate\Support\Facades\Auth;

/**
 * Raises an issue to someone more senior: the level goes up by one, and
 * who it went to and when are kept (the workbook's "Escalation: level,
 * date, recipient"). The recipient is told in the bell.
 */
final readonly class EscalateProjectIssue
{
    public function __construct(private TeamNotifier $notifier) {}

    public function handle(ProjectIssue $issue, User $to): ProjectIssue
    {
        if (! $issue->isUnresolved()) {
            throw InvalidProjectTransition::issueNotOpen($issue->reference);
        }

        if ($issue->project->isArchived()) {
            throw InvalidProjectTransition::projectArchived();
        }

        if ($to->role === null || $to->role->isReadOnly() || $to->is(Auth::user())) {
            throw InvalidProjectTransition::escalationRecipientInvalid();
        }

        $issue->forceFill([
            'escalation_level' => $issue->escalation_level + 1,
            'escalated_to' => $to->getKey(),
            'escalated_at' => now(),
        ])->save();

        $this->notifier->issueEscalated($issue, $to);

        return $issue;
    }
}

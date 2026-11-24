<?php

declare(strict_types=1);

namespace App\Domain\Project\Actions;

use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\ProjectIssue;
use App\Models\User;
use App\Notifications\TeamNotifier;

/**
 * Moves an open issue along: who owns it, the plan, the target date, and
 * whether it is being worked or waiting on someone outside.
 *
 * Resolving, verifying, escalating and lifting a hold are separate steps
 * (ResolveProjectIssue, VerifyProjectIssue, EscalateProjectIssue,
 * LiftProjectHold), because each is recorded with who did it.
 */
final readonly class WorkProjectIssue
{
    public function __construct(private TeamNotifier $notifier) {}

    /**
     * @param  array{status?: string, owner_id?: int|null, target_date?: string|null, action_plan?: string|null,
     *               priority?: string}  $data
     */
    public function handle(ProjectIssue $issue, array $data): ProjectIssue
    {
        if (! $issue->isUnresolved()) {
            throw InvalidProjectTransition::issueNotOpen($issue->reference);
        }

        if ($issue->project->isArchived()) {
            throw InvalidProjectTransition::projectArchived();
        }

        $status = $data['status'] ?? $issue->status;

        if (! in_array($status, [ProjectIssue::OPEN, ProjectIssue::IN_PROGRESS, ProjectIssue::WAITING], true)) {
            throw InvalidProjectTransition::issueIncomplete();
        }

        $previousOwner = $issue->owner_id;

        $issue->fill([
            'status' => $status,
            'owner_id' => array_key_exists('owner_id', $data) ? $data['owner_id'] : $issue->owner_id,
            'target_date' => array_key_exists('target_date', $data) ? $data['target_date'] : $issue->target_date,
            'action_plan' => array_key_exists('action_plan', $data)
                ? (filled($data['action_plan']) ? trim($data['action_plan']) : null)
                : $issue->action_plan,
            'priority' => array_key_exists($data['priority'] ?? '', ProjectIssue::PRIORITIES) ? $data['priority'] : $issue->priority,
        ])->save();

        if ($issue->owner_id !== null && $issue->owner_id !== $previousOwner && ($owner = User::find($issue->owner_id)) !== null) {
            $this->notifier->issueAssigned($issue, $owner);
        }

        return $issue;
    }
}

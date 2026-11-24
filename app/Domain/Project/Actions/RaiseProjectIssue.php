<?php

declare(strict_types=1);

namespace App\Domain\Project\Actions;

use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\ProjectIssue;
use App\Models\User;
use App\Notifications\TeamNotifier;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Logs an issue or blocker against a well.
 *
 * A blocker puts the well On Hold straight away: its stage cannot move
 * until the issue is verified as fixed or a hold exception is recorded
 * (ProjectTransitioner asks IssueRegister).
 */
final readonly class RaiseProjectIssue
{
    public function __construct(private TeamNotifier $notifier) {}

    /**
     * @param  array{category: string, priority: string, description: string, blocks_progress?: bool,
     *               owner_id?: int|null, target_date?: string|null, action_plan?: string|null}  $data
     */
    public function handle(Project $project, array $data): ProjectIssue
    {
        if ($project->isArchived()) {
            throw InvalidProjectTransition::projectArchived();
        }

        if (! array_key_exists($data['category'] ?? '', ProjectIssue::CATEGORIES)
            || ! array_key_exists($data['priority'] ?? '', ProjectIssue::PRIORITIES)
            || trim((string) ($data['description'] ?? '')) === '') {
            throw InvalidProjectTransition::issueIncomplete();
        }

        // On Hold needs an owner and a target resolution date (the client's
        // Status & Issue Controls), so a blocker is never left with nobody on it.
        if (($data['blocks_progress'] ?? false) && (empty($data['owner_id']) || empty($data['target_date']))) {
            throw InvalidProjectTransition::holdNeedsOwnerAndDate();
        }

        $issue = DB::transaction(function () use ($project, $data) {
            $issue = $project->issues()->create([
                // Replaced below once the row has its number.
                'reference' => 'tmp-'.Str::random(10),
                'phase' => $project->status::getMorphClass(),
                'category' => $data['category'],
                'priority' => $data['priority'],
                'description' => trim($data['description']),
                'blocks_progress' => (bool) ($data['blocks_progress'] ?? false),
                'status' => ProjectIssue::OPEN,
                'opened_by' => Auth::id(),
                'owner_id' => $data['owner_id'] ?? null,
                'target_date' => $data['target_date'] ?? null,
                'action_plan' => filled($data['action_plan'] ?? null) ? trim($data['action_plan']) : null,
            ]);

            $issue->forceFill(['reference' => sprintf('ISS-%05d', $issue->getKey())])->save();

            return $issue;
        });

        if ($issue->owner_id !== null && ($owner = User::find($issue->owner_id)) !== null) {
            $this->notifier->issueAssigned($issue, $owner);
        }

        return $issue;
    }
}

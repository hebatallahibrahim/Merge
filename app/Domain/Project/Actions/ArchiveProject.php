<?php

declare(strict_types=1);

namespace App\Domain\Project\Actions;

use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\ProjectArchiveEvent;
use App\Domain\Project\Support\ArchiveChecklist;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Archives a finished well: the record is kept and routine editing stops.
 *
 * The stage does not move. An archived well is still a closed (or
 * cancelled) well; what changes is that its record is locked until
 * someone authorised reopens it (ReopenArchivedProject).
 *
 * The checklist is not a hard stop. A record with something missing can
 * still be archived, but only with the exception written down, so the
 * gap is a decision on the record and not an oversight.
 */
final readonly class ArchiveProject
{
    /**
     * @param  array<int, string>  $confirmed  Keys of the hand confirmations ticked.
     * @param  string|null  $exception  Why the record is archived with something missing.
     */
    public function handle(Project $project, array $confirmed = [], ?string $exception = null): Project
    {
        if ($project->isArchived()) {
            throw InvalidProjectTransition::alreadyArchived();
        }

        if (! $project->status->isTerminal()) {
            throw InvalidProjectTransition::archiveNeedsClosure($project->status->label());
        }

        $exception = filled($exception) ? trim($exception) : null;
        $confirmed = array_values(array_intersect(array_keys(ArchiveChecklist::confirmations($project)), $confirmed));
        $gaps = ArchiveChecklist::gaps($project, $confirmed);

        if ($gaps !== [] && $exception === null) {
            throw InvalidProjectTransition::archiveIncomplete($gaps);
        }

        DB::transaction(function () use ($project, $confirmed, $exception, $gaps) {
            // Read again under a lock, so two people archiving at once
            // leave one log line, not two.
            $stored = Project::whereKey($project->getKey())->lockForUpdate()->first();

            if ($stored?->isArchived()) {
                throw InvalidProjectTransition::alreadyArchived();
            }

            $project->forceFill([
                'archived_at' => now(),
                'archived_by' => Auth::id(),
            ])->save();

            $project->archiveEvents()->create([
                'action' => ProjectArchiveEvent::ARCHIVED,
                'user_id' => Auth::id(),
                'note' => $exception,
                // As it stood, so the log shows what was and was not there.
                'checklist' => [
                    'checks' => ArchiveChecklist::checks($project),
                    'confirmed' => $confirmed,
                    'gaps' => $gaps,
                ],
            ]);
        });

        return $project->refresh();
    }
}

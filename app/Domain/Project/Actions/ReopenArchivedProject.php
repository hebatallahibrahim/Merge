<?php

declare(strict_types=1);

namespace App\Domain\Project\Actions;

use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\ProjectArchiveEvent;
use App\Enums\StaffPermission;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Reopens an archived well so its record can be amended.
 *
 * The client asks that this happen "only with logged authorization": so
 * it is for the roles named in config/wms.php, it needs a reason, and
 * both go on the archive log. The stage is untouched; the well is
 * archived again once the amendment is made.
 */
final readonly class ReopenArchivedProject
{
    public function handle(Project $project, User $user, ?string $reason): Project
    {
        if (! $project->isArchived()) {
            throw InvalidProjectTransition::notArchived();
        }

        if (! self::mayReopen($user)) {
            throw InvalidProjectTransition::notAuthorisedToReopen();
        }

        $reason = filled($reason) ? trim($reason) : null;

        if ($reason === null) {
            throw InvalidProjectTransition::reopenReasonRequired();
        }

        DB::transaction(function () use ($project, $user, $reason) {
            $project->forceFill(['archived_at' => null, 'archived_by' => null])->save();

            $project->archiveEvents()->create([
                'action' => ProjectArchiveEvent::REOPENED,
                'user_id' => $user->getKey(),
                'note' => $reason,
            ]);
        });

        return $project->refresh();
    }

    public static function mayReopen(?User $user): bool
    {
        // A tick on the Staff screen (29 November 2026); Administrators have it.
        return $user !== null && $user->hasStaffPermission(StaffPermission::ReopenArchived);
    }
}

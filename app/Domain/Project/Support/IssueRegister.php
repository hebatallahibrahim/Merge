<?php

declare(strict_types=1);

namespace App\Domain\Project\Support;

use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\ProjectIssue;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The rules around a well's issues: who may do what, and whether the
 * well is On Hold.
 *
 * Who verifies a fix and who may lift a hold are not named in the
 * client's approval matrix yet ("to confirm"). Until they are: anyone
 * who runs projects or signs engineering verifies, and only those who
 * run projects lift a hold, since that lets the well move on.
 */
final class IssueRegister
{
    /** The blockers holding the well, oldest first. */
    public static function holds(Project $project): Collection
    {
        return $project->issues()->holding()->orderBy('id')->get();
    }

    public static function holdsProject(Project $project): bool
    {
        return $project->issues()->holding()->exists();
    }

    /** Raise and work issues: every working role of the charity but Finance, which reviews them. */
    public static function mayWork(?User $user): bool
    {
        return $user?->role?->worksOnProjects() ?? false;
    }

    public static function mayVerify(?User $user): bool
    {
        $role = $user?->role;

        return $role !== null && ($role->managesProjects() || $role->approvesEngineering());
    }

    public static function mayLiftHold(?User $user): bool
    {
        return $user?->role?->managesProjects() ?? false;
    }

    /** "ISS-00004, ISS-00007": for the message a held well shows. */
    public static function references(Collection $issues): string
    {
        return $issues->map(fn (ProjectIssue $i): string => $i->reference)->implode(', ');
    }
}

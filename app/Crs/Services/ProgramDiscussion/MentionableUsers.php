<?php

namespace App\Crs\Services\ProgramDiscussion;

use App\Crs\Models\Project;
use App\Crs\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class MentionableUsers
{
    /**
     * @return Builder<User>
     */
    public function query(Project $project): Builder
    {
        return User::query()
            ->where(function (Builder $query): void {
                $query->permission(['View:Project', 'view project'])
                    ->orWhereHas('roles', function (Builder $roleQuery): void {
                        $roleQuery->whereIn('name', ['super_admin', 'admin']);
                    });
            })
            ->orderBy('name');
    }

    /**
     * @return Collection<int, User>
     */
    public function search(Project $project, string $search, int $limit = 8): Collection
    {
        $search = trim($search);

        $terms = collect(preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY))
            ->take(3)
            ->map(fn(string $t): string => addcslashes($t, '%_\\'));

        $full = addcslashes($search, '%_\\');

        return $this->query($project)
            ->when($terms->isNotEmpty(), function (Builder $query) use ($terms, $full): void {
                foreach ($terms as $term) {
                    $query->where(function (Builder $inner) use ($term): void {
                        $inner->where('name', 'like', '%' . $term . '%')
                            ->orWhere('email', 'like', '%' . $term . '%');
                    });
                }

                // names that start with what was typed come first
                $query->orderByRaw('name LIKE ? DESC', [$full . '%']);
            })
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'name', 'email']);
    }

    public function canBeMentioned(User $user, Project $project): bool
    {
        return $user->can('view', $project);
    }
}

<?php

declare(strict_types=1);

namespace App\Platform;

use App\Crs\Enums\ProjectStatus;
use App\Crs\Models\Partner;
use App\Crs\Models\Project as Programme;
use App\Domain\Project\Models\Project as Well;
use App\Domain\Project\States\Cancelled;
use App\Domain\Project\States\Closed;
use App\Domain\Project\States\Drilling;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * The quick figures and the person's role on each launcher card. Counts
 * only, so the launcher stays fast.
 */
final readonly class LauncherFigures
{
    /**
     * @return array{module: Module, role: string, figures: list<array{value: int, label: string}>}
     */
    public function for(Module $module, User $user): array
    {
        return [
            'module' => $module,
            'role' => $this->role($module, $user),
            'figures' => match ($module) {
                Module::Crs => [
                    ['value' => Programme::query()->notDraft()->count(), 'label' => 'programmes'],
                    ['value' => Programme::query()->notDraft()->where('status', ProjectStatus::Ongoing->value)->count(), 'label' => 'ongoing'],
                    ['value' => Partner::query()->count(), 'label' => 'partners'],
                ],
                Module::Wells => [
                    ['value' => Well::query()->whereNotIn('status', [Closed::$name, Cancelled::$name])->count(), 'label' => 'wells open'],
                    ['value' => Well::query()->where('status', Drilling::$name)->count(), 'label' => 'drilling now'],
                ],
            },
        ];
    }

    private function role(Module $module, User $user): string
    {
        return match ($module) {
            Module::Crs => $user->getRoleNames()
                ->filter(fn (string $role): bool => in_array($role, User::CRS_ROLES, true))
                ->map(fn (string $role): string => Str::headline($role))
                ->implode(', '),
            Module::Wells => (string) $user->role?->label(),
        };
    }
}

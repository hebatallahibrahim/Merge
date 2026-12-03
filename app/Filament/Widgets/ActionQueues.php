<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Domain\Report\Support\DashboardFilters;
use App\Domain\Report\Support\ProjectKpis;
use App\Filament\Pages\Performance;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;
use Illuminate\Support\Str;

/**
 * The management action queues on the Welcome page: how many wells wait
 * on someone, each opening its list on the Performance page. Each count
 * has a bar beside the others, so where the pressure is shows at a
 * glance (client, 2 December 2026).
 */
class ActionQueues extends Widget
{
    use InteractsWithPageFilters;

    protected string $view = 'filament.widgets.action-queues';

    protected static ?int $sort = 4;

    // Lower right of Welcome, in two columns (client, 28 Nov 2026).
    protected int|string|array $columnSpan = 1;

    private const COLOURS = [
        'Overdue' => '#ef4444', 'On Hold' => '#f87171', 'Pending approval' => '#818cf8',
        'Missing evidence' => '#f59e0b', 'Completed, not closed' => '#10b981', 'Reports due' => '#8b5cf6',
    ];

    public static function canView(): bool
    {
        return ! (auth()->user()?->isPartner() ?? true);
    }

    public function getViewData(): array
    {
        // The page's filters narrow the queues too (3 December 2026).
        $counts = collect((new ProjectKpis(DashboardFilters::clean($this->pageFilters)))->queues())->map->count();
        $max = max(1, (int) $counts->max());

        return [
            'queues' => $counts->map(fn (int $count, string $name): array => [
                'name' => $name,
                'count' => $count,
                'colour' => self::COLOURS[$name] ?? '#9ca3af',
                'width' => $count / $max * 100,
                'url' => Performance::getUrl().'#queue-'.Str::slug($name),
            ])->values()->all(),
        ];
    }
}

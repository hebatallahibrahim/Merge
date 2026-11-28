<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Domain\Report\Support\ProjectKpis;
use App\Filament\Pages\Performance;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * The management action queues on the Welcome page: how many wells wait
 * on someone, each opening the Performance page that lists them.
 */
class ActionQueues extends StatsOverviewWidget
{
    protected static ?int $sort = 4;

    /** Welcome page, bottom right, two by two (client, 28 Nov 2026). */
    protected int|string|array $columnSpan = ['default' => 'full', 'lg' => 5];

    protected int|array|null $columns = 2;

    protected ?string $heading = 'Action queues';

    public static function canView(): bool
    {
        return ! (auth()->user()?->isPartner() ?? true);
    }

    protected function getStats(): array
    {
        $colours = ['Overdue' => 'danger', 'On Hold' => 'danger', 'Pending approval' => 'info'];

        return collect((new ProjectKpis)->queues())
            ->map(fn ($projects, string $name): Stat => Stat::make($name, (string) $projects->count())
                ->color($projects->isEmpty() ? 'success' : ($colours[$name] ?? 'warning'))
                ->url(Performance::getUrl()))
            ->values()
            ->all();
    }
}

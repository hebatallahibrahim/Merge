<?php

namespace App\Crs\Filament\Widgets\Dashboard;

use App\Crs\Filament\Pages\ProgramDashboard;
use App\Crs\Services\DashboardMetricsService;
use App\Crs\Support\ReadsDashboardFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ProgramStatusKpiWidget extends StatsOverviewWidget
{
    use ReadsDashboardFilters;
    protected static bool $isDiscovered = false;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->can('ViewAny:Project') ?? false;
    }

    public function getPollingInterval(): ?string
    {
        return null;
    }

    protected function getStats(): array
    {
        try {
            $f = $this->dashboardFilters();
            $metrics = app(DashboardMetricsService::class);
            $attention = $metrics->attentionCount($f);

            return [
                Stat::make('Active Programs', number_format($metrics->activeCount($f)))
                    ->description('Pre-approval, planned and ongoing')
                    ->descriptionIcon('heroicon-m-play-circle')
                    ->color('success'),

                Stat::make('Ongoing', number_format($metrics->ongoingCount($f)))
                    ->description('Currently being executed')
                    ->descriptionIcon('heroicon-m-arrow-path')
                    ->color('primary'),

                Stat::make('Needs Attention', number_format($attention))
                    ->description('On hold, blocked or with an objection')
                    ->descriptionIcon('heroicon-m-exclamation-triangle')
                    ->color($attention > 0 ? 'danger' : 'success'),
            ];
        } catch (\Throwable $e) {
            report($e);

            return [Stat::make('Programs', '—')->description('Data unavailable')->color('gray')];
        }
    }
}
<?php

namespace App\Crs\Filament\Widgets\Dashboard;

use App\Crs\Services\DashboardMetricsService;
use App\Crs\Support\ReadsDashboardFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ProgramFinancialKpiWidget extends StatsOverviewWidget
{
    use ReadsDashboardFilters;
    protected static bool $isDiscovered = false;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = auth()->user();

        return ($user?->can('ViewAny:Project') ?? false);
    }

    public function getPollingInterval(): ?string
    {
        return null;
    }

    protected function getStats(): array
    {
        try {
            $f = app(DashboardMetricsService::class)->financialSummary($this->dashboardFilters());
            $rate = $f['rate'];
            $rateColor = match (true) {
                $rate === null => 'gray',
                $rate >= 80 => 'success',
                $rate >= 50 => 'warning',
                default => 'danger',
            };

            return [
                Stat::make('Award Amount', '$' . number_format($f['award']))
                    ->description("Active programs ({$f['programs']})")
                    ->descriptionIcon('heroicon-m-banknotes')
                    ->color('primary'),

                Stat::make('Completed Amount', $f['completed'] === null ? '—' : '$' . number_format($f['completed']))
                    ->description('Delivered so far')
                    ->descriptionIcon('heroicon-m-check-badge')
                    ->color('success'),

                Stat::make('Completion Rate', $rate === null ? '—' : $rate . '%')
                    ->description('Completed ÷ award amount')
                    ->descriptionIcon('heroicon-m-chart-pie')
                    ->color($rateColor),
            ];
        } catch (\Throwable $e) {
            report($e);

            return [Stat::make('Financial', '—')->description('Data unavailable')->color('gray')];
        }
    }
}
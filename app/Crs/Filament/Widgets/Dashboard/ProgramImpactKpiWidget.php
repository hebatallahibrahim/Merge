<?php

namespace App\Crs\Filament\Widgets\Dashboard;

use App\Crs\Filament\Pages\ProgramDashboard;
use App\Crs\Services\DashboardMetricsService;
use App\Crs\Support\ReadsDashboardFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ProgramImpactKpiWidget extends StatsOverviewWidget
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
        $f = $this->dashboardFilters();
        $period = $f->year ? (string) $f->year : 'all years';

        try {
            $impact = app(DashboardMetricsService::class)->impact($f);

            return [
                Stat::make("Beneficiaries ({$period})", number_format($impact['individuals']))
                    ->description($f->year ? "Individuals in projects started in {$f->year}" : 'Individuals across all projects')
                    ->descriptionIcon('heroicon-m-users')
                    ->color('success'),

                Stat::make("Families ({$period})", number_format($impact['families']))
                    ->description('Households supported')
                    ->descriptionIcon('heroicon-m-home')
                    ->color('primary'),

                Stat::make("Countries ({$period})", number_format($impact['countries']))
                    ->description('Where projects run')
                    ->descriptionIcon('heroicon-m-globe-alt')
                    ->color('info'),
            ];
        } catch (\Throwable $e) {
            report($e);

            return [Stat::make('Impact', '—')->description('Data unavailable')->color('gray')];
        }
    }
}
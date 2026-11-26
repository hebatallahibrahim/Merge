<?php

namespace App\Crs\Filament\Widgets\Dashboard;

use App\Crs\Services\DashboardMetricsService;
use App\Crs\Support\ReadsDashboardFilters;
use Filament\Widgets\Widget;

class FinancialSummaryByTypeWidget extends Widget
{
    use ReadsDashboardFilters;
    protected static bool $isDiscovered = false;

    protected string $view = 'crs.filament.widgets.dashboard.financial-summary-by-type-widget';

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 1];

    public static function canView(): bool
    {
        $user = auth()->user();

        return ($user?->can('ViewAny:Project') ?? false)
            && ($user?->hasAnyRole(['super_admin', 'admin', 'reporter', 'auditor']) ?? false);
    }

    protected function getViewData(): array
    {
        try {
            return ['rows' => app(DashboardMetricsService::class)->financialByType($this->dashboardFilters())];
        } catch (\Throwable $e) {
            report($e);

            return ['rows' => []];
        }
    }
}
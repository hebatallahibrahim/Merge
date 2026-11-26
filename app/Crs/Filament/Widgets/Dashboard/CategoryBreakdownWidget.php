<?php

namespace App\Crs\Filament\Widgets\Dashboard;

use App\Crs\Services\DashboardMetricsService;
use App\Crs\Support\ReadsDashboardFilters;
use Filament\Widgets\Widget;

class CategoryBreakdownWidget extends Widget
{
    use ReadsDashboardFilters;
    protected static bool $isDiscovered = false;

    protected string $view = 'crs.filament.widgets.dashboard.category-breakdown-widget';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = auth()->user();

        return ($user?->can('ViewAny:Project') ?? false);
    }

    protected function getViewData(): array
    {
        $f = $this->dashboardFilters();

        try {
            $rows = app(DashboardMetricsService::class)->categoryBreakdown(8, $f->without('category'));
        } catch (\Throwable $e) {
            report($e);
            $rows = [];
        }

        return [
            'rows' => $rows,
            'max' => max(1, (int) collect($rows)->max('programs')),
            'selected' => $f->category,
        ];
    }
}
<?php

namespace App\Crs\Filament\Widgets\Dashboard;

use App\Crs\Filament\Resources\ProjectResource;
use App\Crs\Helpers\CountryHelper;
use App\Crs\Services\DashboardMetricsService;
use Filament\Widgets\Widget;

class ComplianceAlertsWidget extends Widget
{
    protected static bool $isDiscovered = false;

    protected string $view = 'crs.filament.widgets.dashboard.compliance-alerts-widget';

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 2];

    public static function canView(): bool
    {
        $user = auth()->user();

        return ($user?->can('ViewAny:Project') ?? false);
    }

    protected function getViewData(): array
    {
        try {
            $alerts = app(DashboardMetricsService::class)->complianceAlerts(8);

            $items = array_map(fn(array $i): array => $i + [
                'url' => ProjectResource::getUrl('index', ['openProgram' => $i['id']]),
                'country_name' => $i['country'] ? CountryHelper::counterName($i['country']) : null,
            ], $alerts['items']);

            return ['items' => $items, 'total' => $alerts['total']];
        } catch (\Throwable $e) {
            report($e);

            return ['items' => [], 'total' => 0];
        }
    }
}
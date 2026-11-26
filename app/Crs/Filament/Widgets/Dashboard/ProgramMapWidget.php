<?php

namespace App\Crs\Filament\Widgets\Dashboard;

use App\Crs\Services\DashboardMetricsService;
use App\Crs\Support\ReadsDashboardFilters;
use Filament\Widgets\Widget;
use Throwable;

class ProgramMapWidget extends Widget
{
    use ReadsDashboardFilters;

    protected static bool $isDiscovered = false;

    protected string $view =
        'crs.filament.widgets.dashboard.program-map-widget';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->can('ViewAny:Project') ?? false;
    }

    protected function getViewData(): array
    {
        $filters = $this->dashboardFilters();
        $eligiblePrograms = null;
        $mapUnavailable = false;
        $metrics = app(DashboardMetricsService::class);

        try {
            $eligiblePrograms = array_sum($metrics->statusCounts($filters));
        } catch (Throwable $e) {
            report($e);
        }

        try {
            $rawMarkers = $metrics->countryDistribution($filters);
            $markers = collect($rawMarkers)
                ->map(function ($marker) {

                    $lat = data_get($marker, 'lat');
                    $lng = data_get($marker, 'lng');

                    $programs = data_get($marker, 'programs', 0);
                    $beneficiaries = data_get($marker, 'beneficiaries', 0);

                    return [
                        'code' => (string) data_get($marker, 'code', ''),
                        'name' => trim((string) data_get($marker, 'name', '')),

                        'lat' => is_numeric($lat) ? (float) $lat : null,
                        'lng' => is_numeric($lng) ? (float) $lng : null,

                        'programs' => is_numeric($programs)
                            ? max(0, (int) $programs)
                            : 0,

                        'beneficiaries' => is_numeric($beneficiaries)
                            ? max(0, (int) $beneficiaries)
                            : 0,
                    ];
                })
                ->filter(
                    fn(array $marker) =>
                        $marker['code'] !== ''
                        && $marker['name'] !== ''
                        && $marker['lat'] !== null
                        && $marker['lng'] !== null
                        && $marker['lat'] >= -90
                        && $marker['lat'] <= 90
                        && $marker['lng'] >= -180
                        && $marker['lng'] <= 180
                )
                ->values();

        } catch (Throwable $e) {
            report($e);

            $mapUnavailable = true;
            $markers = collect();
        }

        $mappedPrograms = (int) $markers->sum('programs');

        return [
            'mapUnavailable' => $mapUnavailable || ($markers->isEmpty() && $eligiblePrograms === null),
            'markers' => $markers->all(),

            'countryCount' => $markers->count(),

            'programCount' => $mappedPrograms,

            'unmappedProgramCount' => $eligiblePrograms === null ? null : max(0, $eligiblePrograms - $mappedPrograms),

        ];
    }
}

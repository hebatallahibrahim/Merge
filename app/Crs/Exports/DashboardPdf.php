<?php

namespace App\Crs\Exports;

use App\Crs\Filament\Pages\Dashboard;
use App\Crs\Filament\Widgets\Dashboard\GrowthChartWidget;
use App\Crs\Filament\Widgets\Dashboard\KeyFiguresWidget;
use App\Crs\Filament\Widgets\Dashboard\ProgramMapWidget;
use App\Crs\Filament\Widgets\Dashboard\ProgramStatusChartWidget;
use App\Crs\Filament\Widgets\Dashboard\SectorOverviewWidget;
use App\Crs\Services\DashboardMetricsService;
use App\Crs\Support\DashboardFilters;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Facades\Filament;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DashboardPdf
{
    public function __construct(private readonly DashboardMetricsService $metrics) {}

    public function download(array $filters, string $fund): StreamedResponse
    {
        abort_unless(auth()->user()?->canAccessPanel(Filament::getPanel('crs')) && Dashboard::canAccess(), 403);

        $filters = DashboardFilters::fromArray($filters);
        $pageFilters = [
            'year' => $filters->year,
            'country' => $filters->country,
            'category' => $filters->category,
            'status' => $filters->status?->value,
        ];
        $widgets = [];
        $charts = [];

        foreach ((new Dashboard)->getWidgets() as $widget) {
            if (! $widget::canView() || ! method_exists($widget, 'exportData')) {
                continue;
            }

            $data = $widget === SectorOverviewWidget::class
                ? $widget::exportData($pageFilters, $fund)
                : $widget::exportData($pageFilters);

            if ($widget === ProgramStatusChartWidget::class || is_subclass_of($widget, GrowthChartWidget::class)) {
                $charts[] = $data + ['isPhaseChart' => $widget === ProgramStatusChartWidget::class];
            } else {
                $widgets[$widget] = $data;
            }
        }

        $map = $widgets[ProgramMapWidget::class] ?? null;
        if ($map !== null) {
            $map['markers'] = collect($map['markers'])->sortBy([
                ['programs', 'desc'],
                ['name', 'asc'],
            ])->values()->all();
        }

        $pdf = Pdf::loadView('crs.pdf.dashboard.index', [
            'filters' => array_filter([
                'Year' => $filters->year,
                'Country' => $filters->country === null ? null : ($this->metrics->countryOptions()[$filters->country] ?? $filters->country),
                'Sector' => $filters->category === null ? null : ($this->metrics->categoryOptions()[$filters->category] ?? "Sector #{$filters->category}"),
                'Phase' => $filters->status?->getLabel(),
            ]),
            'groups' => $widgets[KeyFiguresWidget::class]['groups'] ?? [],
            'comparisonYear' => $widgets[KeyFiguresWidget::class]['prevLabel'] ?? null,
            'charts' => $charts,
            'sector' => $widgets[SectorOverviewWidget::class] ?? null,
            'map' => $map,
            'generatedOn' => now()->format('j M Y'),
        ])
            ->setOption([
                'isRemoteEnabled' => false,
                'isJavascriptEnabled' => false,
                'isFontSubsettingEnabled' => true,
            ])
            ->setPaper('a4', 'landscape');

        $pdf->render();
        $renderer = $pdf->getDomPDF();
        $renderer->getCanvas()->page_text(
            754, 567, 'Page {PAGE_NUM} of {PAGE_COUNT}', $renderer->getFontMetrics()->getFont('DejaVu Sans'), 8, [0.33, 0.38, 0.45],
        );

        $content = $pdf->output();

        return response()->streamDownload(static function () use ($content): void {
            echo $content;
        }, 'dashboard.pdf', [
            'Cache-Control' => 'private, no-store',
            'Content-Type' => 'application/pdf',
            'Content-Length' => (string) strlen($content),
        ]);
    }
}

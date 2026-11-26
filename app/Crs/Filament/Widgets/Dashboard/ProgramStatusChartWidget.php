<?php

namespace App\Crs\Filament\Widgets\Dashboard;

use App\Crs\Enums\ProjectStatus;
use App\Crs\Services\DashboardMetricsService;
use App\Crs\Support\ReadsDashboardFilters;
use Filament\Widgets\Widget;

class ProgramStatusChartWidget extends Widget
{
    use ReadsDashboardFilters;

    protected static bool $isDiscovered = false;

    protected string $view = 'crs.filament.widgets.dashboard.program-status-chart-widget';

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 1];

    public static function canView(): bool
    {
        return auth()->user()?->can('ViewAny:Project') ?? false;
    }

    /**
     * Lifecycle order. Yellow ramp = the active pipeline, greys = finished / closed,
     * red = the one status that needs attention.
     *
     * @return array<string, array{0: string, 1: string}> status value => [label, colour]
     */
    private function statuses(): array
    {
        return [
            ProjectStatus::PreApproval->value => ['Pre-approval', '#FFE29A'],
            ProjectStatus::Planned->value => ['Planned', '#FFCF5C'],
            ProjectStatus::Ongoing->value => ['Ongoing', '#FFB81C'],
            ProjectStatus::Completed->value => ['Completed', '#4B5563'],
            ProjectStatus::HoldBlocked->value => ['Hold & blocked', '#DC2626'],
            ProjectStatus::Closed->value => ['Closed', '#9CA3AF'],
            ProjectStatus::Archived->value => ['Archived', '#D1D5DB'],
        ];
    }

    protected function getViewData(): array
    {
        $f = $this->dashboardFilters();

        $base = [
            'title' => ($f->year ? "{$f->year} " : '') . 'Programs by Status',
            'subtitle' => $f->status ? 'Filtered to ' . $f->status->getLabel() : 'Lifecycle of all non-draft programs',
        ];

        try {
            $counts = app(DashboardMetricsService::class)->statusCounts($f);
        } catch (\Throwable $e) {
            report($e);

            return $base + ['empty' => true];
        }

        $rows = [];
        foreach ($this->statuses() as $value => [$label, $color]) {
            $n = (int) ($counts[$value] ?? 0);

            if ($n > 0) {
                $rows[] = ['value' => $value, 'label' => $label, 'color' => $color, 'n' => $n];
            }
        }

        $unclassified = array_sum($counts) - array_sum(array_column($rows, 'n'));

        if ($unclassified > 0) {
            $rows[] = ['label' => 'Status not set or unrecognized', 'color' => '#6B7280', 'n' => $unclassified];
        }

        $total = array_sum(array_column($rows, 'n'));

        if ($total === 0) {
            return $base + ['empty' => true];
        }

        $gap = count($rows) > 1 ? 0.5 : 0.0;
        $cursor = 0.0;
        $slices = [];

        foreach ($rows as $r) {
            $pct = $r['n'] / $total * 100;

            $slices[] = [
                'label' => $r['label'],
                'color' => $r['color'],
                'count' => number_format($r['n']),
                'pct' => $pct < 1 ? '<1%' : round($pct) . '%',
                'share' => round($pct, 2),
                'start' => round($cursor, 3),
                'len' => round(max($pct - $gap, 0.2), 3),
            ];

            $cursor += $pct;
        }

        $count = fn(string ...$values): int => (int) collect($values)->sum(fn(string $v): int => (int) ($counts[$v] ?? 0));

        return $base + [
            'empty' => false,
            'slices' => $slices,
            'total' => number_format($total),
            'totalWord' => $total === 1 ? 'program' : 'programs',
            'tiles' => [
                [
                    'icon' => 'heroicon-o-play-circle',
                    'label' => 'Active',
                    'value' => number_format($count(...app(DashboardMetricsService::class)->activeStatuses())),
                    'hint' => 'Pre-approval, planned and ongoing',
                ],
                [
                    'icon' => 'heroicon-o-check-badge',
                    'label' => 'Completed',
                    'value' => number_format($count(ProjectStatus::Completed->value)),
                    'hint' => 'Programs completed',
                ],
                [
                    'icon' => 'heroicon-o-pause-circle',
                    'label' => 'On hold',
                    'value' => number_format($count(ProjectStatus::HoldBlocked->value)),
                    'hint' => 'On hold or blocked',
                ],
            ],
        ];
    }
}

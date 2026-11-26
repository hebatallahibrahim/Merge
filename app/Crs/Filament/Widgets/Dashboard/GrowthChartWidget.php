<?php

namespace App\Crs\Filament\Widgets\Dashboard;

use App\Crs\Services\DashboardMetricsService;
use App\Crs\Support\ReadsDashboardFilters;
use Carbon\Carbon;
use Filament\Widgets\Widget;

abstract class GrowthChartWidget extends Widget
{
    use ReadsDashboardFilters;

    protected static bool $isDiscovered = false;

    protected string $view = 'crs.filament.widgets.dashboard.growth-chart-widget';

    // one third of the row on xl screens (the dashboard grid is 3 columns)
    protected int|string|array $columnSpan = 1;

    /** 'beneficiaries' | 'cash' | 'inkind' | 'total' | 'cost' */
    abstract protected function metric(): string;

    abstract protected function title(): string;

    /** Bar colour (the only place a metric colour is used). */
    abstract protected function color(): string;

    protected function subtitle(): ?string
    {
        return null;
    }

    protected function icon(): string
    {
        return 'heroicon-o-chart-bar';
    }

    protected function prefix(): string
    {
        return '';
    }

    protected function withProjection(): bool
    {
        return false;
    }

    /** True when a falling value is the good direction (e.g. cost per person). */
    protected function lowerIsBetter(): bool
    {
        return false;
    }

    protected function yearsShown(): int
    {
        return 3;
    }

    protected function format(float $value): string
    {
        return $this->money($value);
    }

    protected function getViewData(): array
    {
        $base = [
            'title' => $this->title(),
            'subtitle' => $this->subtitle(),
            'icon' => $this->icon(),
            'color' => $this->color(),
            'lowerIsBetter' => $this->lowerIsBetter(),
        ];

        try {
            $series = app(DashboardMetricsService::class)
                ->growthSeries($this->metric(), $this->yearsShown(), $this->withProjection(), $this->dashboardFilters());
        } catch (\Throwable $e) {
            report($e);

            return $base + ['empty' => true];
        }

        $years = $series['years'];
        $values = array_filter(array_column($years, 'actual'), fn ($value): bool => $value !== null);

        if ($values === []) {
            return $base + ['empty' => true];
        }

        $peak = max(array_map(fn(array $y): float => $y['projected'] ?? $y['actual'] ?? 0.0, $years));
        [$axisMax, $ticks] = $this->scale($peak > 0 ? $peak : 1.0);

        $bars = array_map(function (array $y) use ($axisMax): array {
            $total = $y['projected'] ?? $y['actual'];

            $notes = [];
            if ($total === null) {
                $notes[] = 'No recorded beneficiaries';
            } elseif ($y['projected'] !== null) {
                $notes[] = 'projection';
                $notes[] = $this->format($y['actual']) . ' to date';
            } elseif ($y['partial']) {
                $notes[] = 'to date';
            }

            return [
                'year' => $y['year'],
                'value' => $total === null ? 'N/A' : $this->format($total),
                'notes' => $notes,
                'total_pct' => round(max(0, $total ?? 0.0) / $axisMax * 100, 2),
                'actual_share' => $total > 0 ? round(max(0, $y['actual']) / $total * 100, 2) : 0,
            ];
        }, $years);

        $last = end($years)['year'];
        $first = $years[0]['year'];

        return $base + [
            'empty' => false,
            'bars' => $bars,
            'ticks' => array_map(fn(float $t): array => [
                'pct' => round($t / $axisMax * 100, 2),
                'label' => $this->format($t),
            ], $ticks),
            'hasProjection' => collect($years)->contains(fn(array $y): bool => $y['projected'] !== null),
            'growth' => $series['growth'],
            'basis' => $series['growth'] === null
                ? null
                : ($series['partial']
                    ? ($series['growthUsesProjection'] ? "Includes {$last} projection" : "{$last} is year to date")
                    : "Full years {$first}–{$last}"),
            'asOf' => $series['partial'] ? Carbon::parse($series['asOf'])->format('M j') : null,
        ];
    }

    private function money(float $value): string
    {
        $abs = abs($value);

        $text = match (true) {
            $abs >= 1e9 => $this->trim($value / 1e9) . 'B',
            $abs >= 1e6 => $this->trim($value / 1e6) . 'M',
            $abs >= 1e3 => number_format($value / 1e3, 0) . 'K',
            default => number_format($value),
        };

        return $this->prefix() . $text;
    }

    private function trim(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2), '0'), '.');
    }

    /** @return array{0: float, 1: list<float>} axis maximum and the tick values */
    private function scale(float $peak, int $steps = 4): array
    {
        // generous headroom: the stacked value labels sit above the tallest bar
        $target = $peak * 1.3;
        $rough = $target / $steps;
        $pow = 10 ** floor(log10($rough));
        $f = $rough / $pow;
        $step = $pow * ($f <= 1 ? 1 : ($f <= 2 ? 2 : ($f <= 5 ? 5 : 10)));
        $axisMax = $step * ceil($target / $step);

        $ticks = [];
        for ($t = 0.0; $t <= $axisMax + 1e-9; $t += $step) {
            $ticks[] = $t;
        }

        return [$axisMax, $ticks];
    }
}

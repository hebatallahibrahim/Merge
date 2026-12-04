<?php

namespace App\Crs\Filament\Widgets\Dashboard;

use App\Crs\Services\DashboardMetricsService;

class SectorOverviewWidget extends FilteredDashboardWidget
{
    protected static bool $isDiscovered = false;

    protected string $view = 'crs.filament.widgets.dashboard.sector-overview-widget';

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 3];

    /** 'all' | 'cash' | 'inkind' (set from the switch in the card header) */
    public string $fund = 'all';

    private const PALETTE = [
        '#F5B21A',
        '#2FA84F',
        '#F2701F',
        '#2EB8C9',
        '#2459A6',
        '#A3262A',
        '#8E44AD',
        '#E4572E',
    ];

    public static function canView(): bool
    {
        $user = auth()->user();

        return ($user?->can('ViewAny:Project') ?? false)
            && ($user?->hasAnyRole(['super_admin', 'admin', 'reporter', 'compliance', 'auditor']) ?? false);
    }

    public function setFund(string $fund): void
    {
        $this->fund = self::normalizeFund($fund);
    }

    public static function exportData(array $filters, string $fund = 'all'): array
    {
        $widget = static::forExport($filters);
        $widget->setFund($fund);

        return $widget->getViewData();
    }

    protected function getViewData(): array
    {
        $f = $this->dashboardFilters();
        $fund = self::normalizeFund($this->fund);

        $copy = match ($fund) {
            'cash' => [
                'subtitle' => 'Cash projects · award amount',
                'total' => 'Total cash funds',
                'tile' => 'Cash funds',
                'of' => 'of cash funds',
                'empty' => 'No cash funds for this selection.',
            ],
            'inkind' => [
                'subtitle' => 'In-kind projects · valuation',
                'total' => 'Total in-kind value',
                'tile' => 'In-kind value',
                'of' => 'of in-kind value',
                'empty' => 'No in-kind donations for this selection.',
            ],
            default => [
                'subtitle' => ($f->status?->getLabel() ?? 'All') . ' projects · cash + in-kind',
                'total' => 'Total aid',
                'tile' => 'Total aid',
                'of' => 'of total aid',
                'empty' => 'No funded projects for this selection.',
            ],
        };

        $base = [
            'title' => ($f->year ? "{$f->year} " : '') . 'Sector Overview',
            'accent' => '#FFB81C',
            'fund' => $fund,
            'funds' => [
                ['key' => 'all', 'label' => 'All'],
                ['key' => 'cash', 'label' => 'Cash'],
                ['key' => 'inkind', 'label' => 'In-kind'],
            ],
            'copy' => $copy,
        ];

        try {
            $metrics = app(DashboardMetricsService::class);

            $data = $metrics->fundsByCategory(7, $f, $fund);
            $order = array_flip(array_keys($metrics->categoryOptions())); // stable colour per sector
        } catch (\Throwable $e) {
            report($e);

            return $base + ['empty' => true];
        }

        $base += [
            'total' => $this->compact($data['total']),
            'totalPrograms' => number_format($data['programs']),
            'totalProgramsWord' => $data['programs'] === 1 ? 'project' : 'crs_projects',
            'totalBeneficiaries' => $this->number($data['beneficiaries']),
        ];

        if ($data['slices'] === []) {
            return $base + ['empty' => true];
        }

        $selected = $f->category;
        $hasSelected = $selected !== null && collect($data['slices'])->contains('id', $selected);
        $gap = count($data['slices']) > 1 ? 0.5 : 0.0;
        $cursor = 0.0;
        $slices = [];
        $otherIndex = null;

        foreach ($data['slices'] as $i => $s) {
            $isOther = isset($s['items']);

            if ($isOther) {
                $otherIndex = $i;
            }

            $slices[] = [
                'name' => $s['name'],
                'amount' => $this->compact($s['amount']),
                'pct' => $this->pct($s['pct']),
                'share' => round($s['pct'], 2),
                'programs' => number_format($s['programs']),
                'programsWord' => $s['programs'] === 1 ? 'project' : 'crs_projects',
                'beneficiaries' => $this->number($s['beneficiaries']),
                'color' => $s['id'] === null ? '#9CA3AF' : self::PALETTE[($order[$s['id']] ?? $s['id']) % count(self::PALETTE)],
                'start' => round($cursor, 3),
                'len' => round(max($s['pct'] - $gap, 0.2), 3),
                'selected' => $hasSelected && $s['id'] === $selected,
                'dim' => $hasSelected && $s['id'] !== $selected,
                'items' => $isOther
                    ? array_map(fn(array $item): array => [
                        'name' => $item['name'],
                        'amount' => $this->compact($item['amount']),
                        'pct' => $this->pct($item['pct']),
                    ], $s['items'])
                    : [],
                'more' => $s['more'] ?? 0,
            ];

            $cursor += $s['pct'];
        }

        return $base + [
            'empty' => false,
            'slices' => $slices,
            'otherIndex' => $otherIndex,
        ];
    }

    private static function normalizeFund(string $fund): string
    {
        return in_array($fund, ['all', 'cash', 'inkind'], true) ? $fund : 'all';
    }

    private function pct(float $value): string
    {
        return $value < 1 ? '<1%' : round($value) . '%';
    }

    private function compact(float $value): string
    {
        $abs = abs($value);

        $text = match (true) {
            $abs >= 1e9 => rtrim(rtrim(number_format($value / 1e9, 2), '0'), '.') . 'B',
            $abs >= 1e6 => rtrim(rtrim(number_format($value / 1e6, 2), '0'), '.') . 'M',
            $abs >= 1e3 => number_format($value / 1e3, 0) . 'K',
            default => number_format($value),
        };

        return '$' . $text;
    }

    private function number(int $n): string
    {
        return match (true) {
            $n >= 1_000_000 => rtrim(rtrim(number_format($n / 1e6, 2), '0'), '.') . 'M',
            $n >= 10_000 => number_format($n / 1e3, 0) . 'K',
            default => number_format($n),
        };
    }
}

<?php

namespace App\Crs\Filament\Widgets\Dashboard;

use App\Crs\Services\DashboardMetricsService;

class KeyFiguresWidget extends FilteredDashboardWidget
{
    protected static bool $isDiscovered = false;

    protected string $view = 'crs.filament.widgets.dashboard.key-figures-widget';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->can('ViewAny:Project') ?? false;
    }

    private static function canSeeMoney(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin', 'reporter', 'compliance', 'auditor']) ?? false;
    }

    protected function getViewData(): array
    {
        $f = $this->dashboardFilters();
        $metrics = app(DashboardMetricsService::class);

        try {
            $cur = $metrics->kpis($f);
            // with a year selected, every card is compared with the previous year (same sector/country)
            $prev = $f->year ? $metrics->kpis($f->withYear($f->year - 1)) : null;
        } catch (\Throwable $e) {
            report($e);

            return ['groups' => [], 'prevLabel' => null];
        }

        $trend = fn(string $key): ?int => $prev ? $this->delta($cur[$key], $prev[$key]) : null;
        $share = fn(float $part, float $whole): int => $whole > 0 ? (int) round($part / $whole * 100) : 0;

        $impact = [
            [
                'label' => 'Total projects',
                // 'hero' => true,
                'icon' => 'heroicon-o-rectangle-stack',
                'value' => $this->count($cur['programs']),
                'exact' => number_format($cur['programs']),
                'sub' => number_format($cur['active']) . ' active · ' . number_format($cur['completed']) . ' completed',
                'trend' => $trend('programs'),
                'hint' => 'All non-draft projects',
            ],
            [
                'label' => 'Ongoing projects',
                'icon' => 'heroicon-o-play-circle',
                'value' => $this->count($cur['ongoing']),
                'exact' => number_format($cur['ongoing']),
                'sub' => $share($cur['ongoing'], $cur['programs']) . '% of all projects',
                'trend' => $trend('ongoing'),
                'hint' => 'Projects currently being executed',
            ],
            [
                'label' => 'Beneficiaries',
                'icon' => 'heroicon-o-users',

                'value' => $this->count($cur['individuals']),
                'exact' => number_format($cur['individuals']),
                'sub' => $cur['countries'] . ' mapped ' . ($cur['countries'] === 1 ? 'location' : 'locations'),
                'trend' => $trend('individuals'),
                'hint' => 'Individuals in the selected projects',
            ],
            [
                'label' => 'Families',
                'icon' => 'heroicon-o-home',
                'value' => $this->count($cur['families']),
                'exact' => number_format($cur['families']),
                'sub' => 'Households supported',
                'trend' => $trend('families'),
                'hint' => 'Families / households in the selected projects',
            ],
        ];

        $groups = [['title' => 'Impact', 'cards' => $impact]];

        if (self::canSeeMoney()) {
            $cashPct = $share($cur['cash'], $cur['budget']);
            $efficiency = $cur['efficiency'];
            $costPerPerson = $cur['cost_per_person'];
            $peoplePerThousand = $efficiency === null ? null : $efficiency * 1000;

            $groups[] = [
                'title' => 'Funding',
                'cards' => [
                    [
                        'label' => 'Total budget',
                        'icon' => 'heroicon-o-banknotes',
                        // 'hero' => true,
                        'value' => $this->money($cur['budget']),
                        'exact' => '$' . number_format($cur['budget']),
                        'sub' => $cur['budget'] > 0 ? null : 'No funds recorded',
                        'split' => $cur['budget'] > 0 ? ['cash' => $cashPct, 'inkind' => 100 - $cashPct] : null,
                        'trend' => $trend('budget'),
                        'hint' => 'Cash award amount + in-kind valuation',
                    ],
                    [
                        'label' => 'Cash (award amount)',
                        'icon' => 'heroicon-o-currency-dollar',
                        'value' => $this->money($cur['cash']),
                        'exact' => '$' . number_format($cur['cash']),
                        'sub' => $share($cur['cash'], $cur['budget']) . '% of budget · ' . number_format($cur['cash_programs']) . ' ' . ($cur['cash_programs'] === 1 ? 'project' : 'crs_projects'),
                        'trend' => $trend('cash'),
                        'hint' => 'Award amount of Cash projects',
                    ],
                    [
                        'label' => 'In-kind (valuation)',
                        'icon' => 'heroicon-o-gift',
                        'value' => $this->money($cur['inkind']),
                        'exact' => '$' . number_format($cur['inkind']),
                        'sub' => $share($cur['inkind'], $cur['budget']) . '% of budget · ' . number_format($cur['inkind_programs']) . ' ' . ($cur['inkind_programs'] === 1 ? 'project' : 'crs_projects'),
                        'trend' => $trend('inkind'),
                        'hint' => 'Valuation of In-kind projects',
                    ],
                    [
                        'label' => 'Efficiency',
                        'icon' => 'heroicon-o-bolt',
                        'hint' => 'Based on total aid (cash + in-kind) and people reached',
                        'metrics' => [
                            [
                                'label' => 'Cost per person',
                                'value' => $costPerPerson === null ? '—' : '$' . number_format($costPerPerson, 2),
                                'description' => $costPerPerson === null ? 'No people recorded' : 'Cash and in-kind aid',
                                'trend' => $trend('cost_per_person'),
                            ],
                            [
                                'label' => 'People reached per dollar',
                                'value' => match (true) {
                                    $efficiency === null => '—',
                                    $efficiency === 0.0 => '0',
                                    $efficiency < 0.001 => '<0.001',
                                    default => number_format($efficiency, $efficiency >= 1 ? 2 : 3),
                                },
                                'description' => match (true) {
                                    $peoplePerThousand === null => 'No funding recorded',
                                    $peoplePerThousand === 0.0 => '0 people per $1,000',
                                    $peoplePerThousand < 1 => 'Fewer than 1 per $1,000',
                                    default => 'About ' . number_format($peoplePerThousand) . ' per $1,000',
                                },
                                'trend' => $trend('efficiency'),
                            ],
                        ],
                    ],
                ],
            ];
        }

        return [
            'groups' => $groups,
            'prevLabel' => $f->year ? (string) ($f->year - 1) : null,
        ];
    }

    private function delta(float|int|null $cur, float|int|null $prev): ?int
    {
        if ($cur === null || $prev === null || (float) $prev <= 0) {
            return null;
        }

        return (int) round(($cur - $prev) / $prev * 100);
    }

    private function count(int|float $n): string
    {
        return $n >= 1_000_000
            ? rtrim(rtrim(number_format($n / 1e6, 2), '0'), '.') . 'M'
            : number_format($n);
    }

    private function money(float $v): string
    {
        return '$' . match (true) {
            $v >= 1e9 => rtrim(rtrim(number_format($v / 1e9, 2), '0'), '.') . 'B',
            $v >= 1e6 => rtrim(rtrim(number_format($v / 1e6, 2), '0'), '.') . 'M',
            default => number_format($v),
        };
    }
}

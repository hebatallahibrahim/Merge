<?php

namespace App\Crs\Services;

use App\Crs\Enums\ProjectStatus;
use App\Crs\Helpers\CountryHelper;
use App\Crs\Models\Project;
use App\Crs\Support\DashboardFilters;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardMetricsService
{
    private const VERSION_KEY = 'dashboard.version';

    /* ------------------------------------------------------------------ */
    /*  Filters                                                            */
    /* ------------------------------------------------------------------ */

    /**
     * Applies year (by start_date), sector (including sub-categories), country, and status.
     * Works on Eloquent and base builders; $table is the projects table or its alias.
     */
    public function applyFilters(EloquentBuilder|QueryBuilder $query, ?DashboardFilters $f, string $table = 'crs_projects'): EloquentBuilder|QueryBuilder
    {
        if (!$f) {
            return $query;
        }

        if ($f->year) {
            $query->whereBetween("{$table}.start_date", ["{$f->year}-01-01 00:00:00", "{$f->year}-12-31 23:59:59"]);
        }

        if ($f->category) {
            $category = $f->category;

            $query->whereIn("{$table}.category_id", function ($sub) use ($category): void {
                $sub->select('id')->from('categories')
                    ->where('id', $category)
                    ->orWhere('main_category_id', $category);
            });
        }

        if ($f->country) {
            $query->whereRaw(CountryHelper::programCountryCode($table) . ' = ?', [$f->country]);
        }

        if ($f->status) {
            $query->where("{$table}.status", $f->status->value);
        }

        return $query;
    }

    /** Non-draft programs with the filters applied. */
    private function programs(?DashboardFilters $f): EloquentBuilder
    {
        /** @var EloquentBuilder $q */
        $q = $this->applyFilters(Project::query()->notDraft(), $f);

        return $q;
    }

    /** @return array<int, string> main categories (id => name) */
    public function categoryOptions(): array
    {
        return $this->remember('options.categories', 7200, fn(): array => DB::table('categories')
            ->whereNull('main_category_id')
            ->orderBy('name')
            ->pluck('name', 'id')
            ->map(fn($n): string => (string) $n)
            ->all());
    }

    /** @return array<int, string> years that have programs, newest first */
    public function yearOptions(): array
    {
        return $this->remember('options.years', 7200, function (): array {
            $years = Project::query()->notDraft()
                ->whereNotNull('start_date')
                ->toBase()
                ->selectRaw('DISTINCT YEAR(start_date) as y')
                ->pluck('y')
                ->map(fn($y): int => (int) $y)
                ->push(now()->year)
                ->unique()
                ->sortDesc()
                ->values();

            return $years->mapWithKeys(fn(int $y): array => [$y => (string) $y])->all();
        });
    }

    /** @return array<string, string> countries that have programs (code => name) */
    public function countryOptions(): array
    {
        return $this->remember('options.countries', 7200, fn (): array => CountryHelper::programCountryOptions());
    }

    /* ------------------------------------------------------------------ */
    /*  Status                                                             */
    /* ------------------------------------------------------------------ */

    /** @return list<string> */
    public function activeStatuses(): array
    {
        return [
            ProjectStatus::PreApproval->value,
            ProjectStatus::Planned->value,
            ProjectStatus::Ongoing->value,
        ];
    }

    /** @return array<string, int> status value => programs (drafts and deleted excluded) */
    public function statusCounts(?DashboardFilters $f = null): array
    {
        $f ??= new DashboardFilters();

        return $this->remember("status_counts.{$f->key()}", 1800, fn(): array => $this->programs($f)
            ->toBase()
            ->selectRaw('status, COUNT(*) as n')
            ->groupBy('status')
            ->pluck('n', 'status')
            ->map(fn($n): int => (int) $n)
            ->all());
    }

    public function activeCount(?DashboardFilters $f = null): int
    {
        $counts = $this->statusCounts($f);

        return (int) collect($this->activeStatuses())->sum(fn(string $s): int => $counts[$s] ?? 0);
    }

    public function ongoingCount(?DashboardFilters $f = null): int
    {
        return $this->statusCounts($f)[ProjectStatus::Ongoing->value] ?? 0;
    }

    /** Programs on hold / blocked, or with an objection. */
    public function attentionCount(?DashboardFilters $f = null): int
    {
        $f ??= new DashboardFilters();

        return $this->remember("attention_count.{$f->key()}", 900, fn(): int => $this->programs($f)
            ->where(function ($q): void {
                $q->where('status', ProjectStatus::HoldBlocked->value)
                    ->orWhere('objection', true);
            })
            ->count());
    }

    /* ------------------------------------------------------------------ */
    /*  Impact                                                             */
    /* ------------------------------------------------------------------ */

    /**
     * Beneficiaries come from the nationality_project pivot (the source of truth).
     *
     * @return array{individuals: int, families: int, countries: int}
     */
    public function impact(?DashboardFilters $f = null): array
    {
        $f ??= new DashboardFilters();

        return $this->remember("impact.{$f->key()}", 1800, function () use ($f): array {
            $sums = DB::table('nationality_project')
                ->whereIn('project_id', $this->programs($f)->select('crs_projects.id'))
                ->selectRaw('COALESCE(SUM(individuals), 0) as individuals, COALESCE(SUM(families_households), 0) as families')
                ->first();

            return [
                'individuals' => (int) ($sums->individuals ?? 0),
                'families' => (int) ($sums->families ?? 0),
                'countries' => count($this->countryDistribution($f)),
            ];
        });
    }


    /**
     * Every headline number for the Key Figures strip, for one filter set.
     *
     * @return array{
     *     individuals: int, families: int, countries: int,
     *     programs: int, active: int, ongoing: int, completed: int,
     *     cash: float, inkind: float, budget: float,
     *     cash_programs: int, inkind_programs: int,
     *     efficiency: ?float, cost_per_person: ?float
     * }
     */
    public function kpis(?DashboardFilters $f = null): array
    {
        $f ??= new DashboardFilters();

        return $this->remember("kpis.{$f->key()}", 1800, function () use ($f): array {
            $impact = $this->impact($f);

            $row = $this->programs($f)
                ->toBase()
                ->selectRaw(
                    "COUNT(*) as programs,
                     COALESCE(SUM(status = ?), 0) as ongoing,
                     COALESCE(SUM(status IN (?, ?, ?)), 0) as active,
                     COALESCE(SUM(status = ?), 0) as completed,
                     COALESCE(SUM(CASE WHEN donate_type = 'Cash' THEN award_amount ELSE 0 END), 0) as cash,
                     COALESCE(SUM(CASE WHEN donate_type = 'In_kind' THEN valuation ELSE 0 END), 0) as inkind,
                     COALESCE(SUM(donate_type = 'Cash'), 0) as cash_programs,
                     COALESCE(SUM(donate_type = 'In_kind'), 0) as inkind_programs",
                    [
                        ProjectStatus::Ongoing->value,
                        ...$this->activeStatuses(),
                        ProjectStatus::Completed->value,
                    ],
                )
                ->first();

            $cash = (float) ($row->cash ?? 0);
            $inkind = (float) ($row->inkind ?? 0);
            $budget = $cash + $inkind;
            $people = $impact['individuals'];

            return [
                'individuals' => $people,
                'families' => $impact['families'],
                'countries' => $impact['countries'],
                'programs' => (int) ($row->programs ?? 0),
                'active' => (int) ($row->active ?? 0),
                'ongoing' => (int) ($row->ongoing ?? 0),
                'completed' => (int) ($row->completed ?? 0),
                'cash' => $cash,
                'inkind' => $inkind,
                'budget' => $budget,
                'cash_programs' => (int) ($row->cash_programs ?? 0),
                'inkind_programs' => (int) ($row->inkind_programs ?? 0),
                'efficiency' => $budget > 0 ? $people / $budget : null,
                'cost_per_person' => $people > 0 ? $budget / $people : null,
            ];
        });
    }

    /* ------------------------------------------------------------------ */
    /*  Financial                                                          */
    /* ------------------------------------------------------------------ */

    /**
     * Award vs completed amounts for active programs.
     *
     * @return array{award: float, completed: ?float, rate: ?float, programs: int}
     */
    public function financialSummary(?DashboardFilters $f = null): array
    {
        $f ??= new DashboardFilters();

        return $this->remember("financial_summary.{$f->key()}", 3600, function () use ($f): array {
            $completedSql = Schema::hasColumn('crs_projects', 'completion_amount')
                ? 'COALESCE(SUM(completion_amount), 0)'
                : 'NULL';

            $row = $this->programs($f)
                ->whereIn('status', $this->activeStatuses())
                ->toBase()
                ->selectRaw("COALESCE(SUM(award_amount), 0) as award, {$completedSql} as completed, COUNT(*) as programs")
                ->first();

            $award = (float) ($row->award ?? 0);
            $completed = ($row->completed ?? null) === null ? null : (float) $row->completed;

            return [
                'award' => $award,
                'completed' => $completed,
                'rate' => ($completed !== null && $award > 0) ? round($completed / $award * 100, 1) : null,
                'programs' => (int) ($row->programs ?? 0),
            ];
        });
    }

    /**
     * Cash vs In-kind totals (all non-draft programs).
     *
     * @return list<array{type: string, award: float, completed: ?float, programs: int}>
     */
    public function financialByType(?DashboardFilters $f = null): array
    {
        $f ??= new DashboardFilters();

        return $this->remember("financial_by_type.{$f->key()}", 3600, function () use ($f): array {
            $completedSql = Schema::hasColumn('crs_projects', 'completion_amount')
                ? 'COALESCE(SUM(completion_amount), 0)'
                : 'NULL';

            return $this->programs($f)
                ->toBase()
                ->selectRaw("donate_type, COALESCE(SUM(award_amount), 0) as award, {$completedSql} as completed, COUNT(*) as programs")
                ->groupBy('donate_type')
                ->get()
                ->map(fn($r): array => [
                    'type' => match ($r->donate_type) {
                        'Cash' => 'Cash',
                        'In_kind' => 'In-kind',
                        default => 'Not set',
                    },
                    'award' => (float) $r->award,
                    'completed' => $r->completed === null ? null : (float) $r->completed,
                    'programs' => (int) $r->programs,
                ])
                ->sortByDesc('award')
                ->values()
                ->all();
        });
    }

    /* ------------------------------------------------------------------ */
    /*  Compliance                                                         */
    /* ------------------------------------------------------------------ */

    /**
     * Programs that need attention, most urgent first.
     *
     * @return array{total: int, items: list<array<string, mixed>>}
     */
    public function complianceAlerts(int $limit = 8, ?DashboardFilters $f = null): array
    {
        $f ??= new DashboardFilters();
        $today = now()->toDateString();

        return $this->remember("compliance.{$today}.{$limit}.{$f->key()}", 900, function () use ($today, $limit, $f): array {
            $base = fn() => $this->programs($f)->where(function ($q) use ($today): void {
                $q->where('objection', true)
                    ->orWhere('status', ProjectStatus::HoldBlocked->value)
                    ->orWhere(function ($q) use ($today): void {
                        $q->whereNotNull('completion_report_due_date')
                            ->whereDate('completion_report_due_date', '<', $today)
                            ->where(fn($r) => $r->where('report', false)->orWhereNull('report'));
                    })
                    ->orWhere(function ($q) use ($today): void {
                        $q->whereNotNull('interim_report_due_date')
                            ->whereDate('interim_report_due_date', '<', $today)
                            ->where(fn($r) => $r->where('interim_report', false)->orWhereNull('interim_report'));
                    });
            });

            $total = $base()->count();

            $rows = $base()
                ->orderByDesc('objection')
                ->orderBy('completion_report_due_date')
                ->limit(60)
                ->get([
                    'id',
                    'project_code',
                    'title',
                    'country',
                    'status',
                    'objection',
                    'report',
                    'interim_report',
                    'completion_report_due_date',
                    'interim_report_due_date',
                ]);

            $daysLate = fn($date): int => max(1, (int) Carbon::parse($date)->startOfDay()->diffInDays(now()->startOfDay()));

            $items = [];

            foreach ($rows as $p) {
                $reasons = [];
                $priority = 9;
                $late = 0;

                if ($p->objection) {
                    $reasons[] = 'Objection';
                    $priority = min($priority, 1);
                }

                if ($p->completion_report_due_date && Carbon::parse($p->completion_report_due_date)->lt(now()->startOfDay()) && !$p->report) {
                    $n = $daysLate($p->completion_report_due_date);
                    $reasons[] = "Completion report overdue ({$n}d)";
                    $priority = min($priority, 2);
                    $late = max($late, $n);
                }

                if ($p->interim_report_due_date && Carbon::parse($p->interim_report_due_date)->lt(now()->startOfDay()) && !$p->interim_report) {
                    $n = $daysLate($p->interim_report_due_date);
                    $reasons[] = "Interim report overdue ({$n}d)";
                    $priority = min($priority, 3);
                    $late = max($late, $n);
                }

                $status = $p->status instanceof ProjectStatus ? $p->status->value : (string) $p->status;
                if ($status === ProjectStatus::HoldBlocked->value) {
                    $reasons[] = 'On hold / blocked';
                    $priority = min($priority, 4);
                }

                if ($reasons === []) {
                    continue;
                }

                $items[] = [
                    'id' => $p->id,
                    'code' => $p->project_code,
                    'title' => $p->title,
                    'country' => $p->country,
                    'reasons' => $reasons,
                    'priority' => $priority,
                    'late' => $late,
                ];
            }

            usort($items, fn(array $a, array $b): int => [$a['priority'], -$a['late']] <=> [$b['priority'], -$b['late']]);

            return ['total' => $total, 'items' => array_slice($items, 0, $limit)];
        });
    }

    /* ------------------------------------------------------------------ */
    /*  Sector + map                                                       */
    /* ------------------------------------------------------------------ */

    /**
     * Top-level categories by number of programs, with beneficiaries (from the pivot).
     *
     * @return list<array{id: int, name: string, programs: int, beneficiaries: int}>
     */
    public function categoryBreakdown(int $limit = 8, ?DashboardFilters $f = null): array
    {
        $f ??= new DashboardFilters();

        return $this->remember("category_breakdown.{$limit}.{$f->key()}", 7200, function () use ($limit, $f): array {
            $q = DB::table('crs_projects as p')
                ->join('categories as c', 'c.id', '=', 'p.category_id')
                ->leftJoin('nationality_project as np', 'np.project_id', '=', 'p.id')
                ->whereNull('p.deleted_at')
                ->whereNull('c.main_category_id')
                ->where(fn($q) => $q->where('p.status', '!=', ProjectStatus::Draft->value)->orWhereNull('p.status'));

            $this->applyFilters($q, $f, 'p');

            return $q->groupBy('c.id', 'c.name')
                ->selectRaw('c.id, c.name, COUNT(DISTINCT p.id) as programs, COALESCE(SUM(np.individuals), 0) as beneficiaries')
                ->orderByDesc('programs')
                ->limit($limit)
                ->get()
                ->map(fn($r): array => [
                    'id' => (int) $r->id,
                    'name' => (string) $r->name,
                    'programs' => (int) $r->programs,
                    'beneficiaries' => (int) $r->beneficiaries,
                ])
                ->all();
        });
    }

    /**
     * One bubble per country that has programs.
     *
     * @return list<array{code: string, name: string, lat: float, lng: float, programs: int, beneficiaries: int}>
     */
    public function countryDistribution(?DashboardFilters $f = null): array
    {
        $f ??= new DashboardFilters();

        return $this->remember("country_distribution.v2.{$f->key()}", 7200, function () use ($f): array {
            $centroids = CountryHelper::programMapCentroids();

            $countryCode = CountryHelper::programCountryCode('p');
            $programs = DB::table('crs_projects as p')
                ->select('p.id')
                ->selectRaw("{$countryCode} as country_code")
                ->whereNull('p.deleted_at')
                ->whereRaw("{$countryCode} <> ?", ['GL'])
                ->where(fn($q) => $q->where('p.status', '!=', ProjectStatus::Draft->value)->orWhereNull('p.status'));

            $this->applyFilters($programs, $f, 'p');

            return DB::query()->fromSub($programs, 'programs_by_country')
                ->leftJoin('nationality_project as np', 'np.project_id', '=', 'programs_by_country.id')
                ->groupBy('programs_by_country.country_code')
                ->select('programs_by_country.country_code')
                ->selectRaw('COUNT(DISTINCT programs_by_country.id) as programs, COALESCE(SUM(np.individuals), 0) as beneficiaries')
                ->get()
                ->filter(fn($r): bool => isset($centroids[$r->country_code]))
                ->map(function ($r) use ($centroids): array {
                    $code = $r->country_code;

                    return [
                        'code' => $code,
                        'name' => $code === 'TS' ? 'Turkey–Syria' : (CountryHelper::counterName($code) ?: $code),
                        'lat' => (float) $centroids[$code][0],
                        'lng' => (float) $centroids[$code][1],
                        'programs' => (int) $r->programs,
                        'beneficiaries' => (int) $r->beneficiaries,
                    ];
                })
                ->values()
                ->all();
        });
    }

    /* ------------------------------------------------------------------ */
    /*  Growth charts                                                      */
    /* ------------------------------------------------------------------ */

    /**
     * Yearly totals for one metric. The window ends on the selected year (or the current one),
     * and the run-rate projection only applies when that year is the current year.
     *
     * @param  'beneficiaries'|'cash'|'inkind'|'total'|'cost'  $metric
     * @return array{
     *     years: list<array{year: int, actual: ?float, projected: ?float, partial: bool}>,
     *     growth: ?int,
     *     growthUsesProjection: bool,
     *     partial: bool,
     *     asOf: string
     * }
     */
    public function growthSeries(string $metric, int $years = 3, bool $project = false, ?DashboardFilters $f = null): array
    {
        $f ??= new DashboardFilters();
        $today = now();
        $current = $today->year;
        $end = $f->year ?? $current;
        $from = $end - $years + 1;
        $isCurrent = $end === $current;
        $scope = $f->without('year');

        $key = "growth.{$metric}.{$from}.{$end}." . ($project ? 'p' : 'n') . ".{$scope->key()}.{$today->toDateString()}";

        return $this->remember($key, 3600, function () use ($metric, $from, $end, $current, $project, $today, $scope, $isCurrent): array {
            if ($from <= $current && $end >= $current) {
                $totals = $this->yearlyTotals($metric, $from, $today->toDateString(), $scope);

                if ($end > $current) {
                    $totals += $this->yearlyTotals($metric, $current + 1, "{$end}-12-31", $scope);
                }
            } else {
                $totals = $this->yearlyTotals($metric, $from, "{$end}-12-31", $scope);
            }

            $elapsed = $today->dayOfYear / ($today->isLeapYear() ? 366 : 365);

            $list = [];
            for ($year = $from; $year <= $end; $year++) {
                $actual = $totals[$year] ?? ($metric === 'cost' ? null : 0.0);
                $partial = $year === $current;

                $projected = ($isCurrent && $partial && $project && $elapsed >= 0.16 && $actual > 0)
                    ? $actual / $elapsed
                    : null;

                $list[] = ['year' => $year, 'actual' => $actual, 'projected' => $projected, 'partial' => $partial];
            }

            $values = array_map(fn(array $y): ?float => $y['projected'] ?? $y['actual'], $list);
            $changes = [];
            for ($i = 1; $i < count($values); $i++) {
                if ($values[$i] !== null && $values[$i - 1] > 0) {
                    $changes[] = ($values[$i] - $values[$i - 1]) / $values[$i - 1] * 100;
                }
            }

            return [
                'years' => $list,
                'growth' => $changes === [] ? null : (int) round(array_sum($changes) / count($changes)),
                'growthUsesProjection' => end($list)['projected'] !== null,
                'partial' => $isCurrent,
                'asOf' => $today->toDateString(),
            ];
        });
    }

    /** @return array<int, float> year => total */
    private function yearlyTotals(string $metric, int $from, string $through, DashboardFilters $f): array
    {
        if ($metric === 'cost') {
            $aid = $this->yearlyTotals('total', $from, $through, $f);
            $people = $this->yearlyTotals('beneficiaries', $from, $through, $f);

            $out = [];
            foreach ($people as $year => $count) {
                if ($count > 0) {
                    $out[$year] = ($aid[$year] ?? 0.0) / $count;
                }
            }

            return $out;
        }
        $range = ["{$from}-01-01 00:00:00", "{$through} 23:59:59"];

        $rows = match ($metric) {
            'beneficiaries' => $this->applyFilters(
                DB::table('nationality_project as np')
                    ->join('crs_projects as p', 'p.id', '=', 'np.project_id')
                    ->whereNull('p.deleted_at')
                    ->where(fn($q) => $q->where('p.status', '!=', ProjectStatus::Draft->value)->orWhereNull('p.status'))
                    ->whereBetween('p.start_date', $range),
                $f,
                'p',
            )
                ->selectRaw('YEAR(p.start_date) as y, COALESCE(SUM(np.individuals), 0) as v')
                ->groupByRaw('YEAR(p.start_date)')
                ->get(),

            'cash' => $this->applyFilters(
                Project::query()->notDraft()->where('donate_type', 'Cash')->whereBetween('start_date', $range),
                $f,
            )
                ->toBase()
                ->selectRaw('YEAR(start_date) as y, COALESCE(SUM(award_amount), 0) as v')
                ->groupByRaw('YEAR(start_date)')
                ->get(),

            'inkind' => $this->applyFilters(
                Project::query()->notDraft()->where('donate_type', 'In_kind')->whereBetween('start_date', $range),
                $f,
            )
                ->toBase()
                ->selectRaw('YEAR(start_date) as y, COALESCE(SUM(valuation), 0) as v')
                ->groupByRaw('YEAR(start_date)')
                ->get(),
            'total' => $this->applyFilters(
                Project::query()->notDraft()->whereBetween('start_date', $range),
                $f,
            )
                ->toBase()
                ->selectRaw("YEAR(start_date) as y, COALESCE(SUM(CASE WHEN donate_type = 'Cash' THEN award_amount WHEN donate_type = 'In_kind' THEN valuation ELSE 0 END), 0) as v")
                ->groupByRaw('YEAR(start_date)')
                ->get(),
        };

        return $rows->pluck('v', 'y')->map(fn($v): float => (float) $v)->all();
    }

    /**
     * Funds by main category for one fund type: top N plus an "Other" bucket,
     * with programs and beneficiaries.
     *
     * @param  'all'|'cash'|'inkind'  $fund
     * @return array{
     *     total: float, programs: int, beneficiaries: int,
     *     slices: list<array<string, mixed>>
     * }
     */
    public function fundsByCategory(int $limit = 6, ?DashboardFilters $f = null, string $fund = 'all'): array
    {
        $f ??= new DashboardFilters();
        $fund = in_array($fund, ['all', 'cash', 'inkind'], true) ? $fund : 'all';

        return $this->remember("funds_by_category.{$fund}.{$limit}.{$f->key()}", 3600, function () use ($limit, $f, $fund): array {
            $amount = match ($fund) {
                'cash' => 'p.award_amount',
                'inkind' => 'p.valuation',
                default => "CASE WHEN p.donate_type = 'Cash' THEN p.award_amount WHEN p.donate_type = 'In_kind' THEN p.valuation ELSE 0 END",
            };

            $q = DB::table('crs_projects as p')
                ->leftJoin('categories as c0', 'c0.id', '=', 'p.category_id')
                // a program in a sub-category counts under its main category
                ->leftJoin('categories as c', 'c.id', '=', DB::raw('COALESCE(c0.main_category_id, c0.id)'))
                ->whereNull('p.deleted_at')
                ->where(fn($q) => $q->where('p.status', '!=', ProjectStatus::Draft->value)->orWhereNull('p.status'));

            if ($fund === 'cash') {
                $q->where('p.donate_type', 'Cash');
            } elseif ($fund === 'inkind') {
                $q->where('p.donate_type', 'In_kind');
            }

            $this->applyFilters($q, $f, 'p');

            // beneficiaries via a per-program subquery, so amounts are not multiplied by pivot rows
            $rows = $q->groupBy('c.id', 'c.name')
                ->selectRaw("
                    c.id,
                    c.name,
                    COALESCE(SUM({$amount}), 0) as amount,
                    COUNT(*) as programs,
                    COALESCE(SUM((SELECT COALESCE(SUM(np.individuals), 0) FROM nationality_project np WHERE np.project_id = p.id)), 0) as beneficiaries
                ")
                ->get()
                ->map(fn($r): array => [
                    'id' => $r->id === null ? null : (int) $r->id,
                    'name' => $r->name ? (string) $r->name : 'Uncategorized',
                    'amount' => (float) $r->amount,
                    'programs' => (int) $r->programs,
                    'beneficiaries' => (int) $r->beneficiaries,
                ]);

            $summary = [
                'total' => (float) $rows->sum('amount'),
                'programs' => (int) $rows->sum('programs'),
                'beneficiaries' => (int) $rows->sum('beneficiaries'),
            ];

            $rows = $rows->filter(fn(array $r): bool => $r['amount'] > 0)
                ->sortByDesc('amount')
                ->values();

            $total = (float) $rows->sum('amount');

            if ($total <= 0) {
                return $summary + ['slices' => []];
            }

            $slices = $rows->take($limit)->all();
            $rest = $rows->slice($limit);

            if ($rest->isNotEmpty()) {
                $slices[] = [
                    'id' => null,
                    'name' => 'Other (' . $rest->count() . ')',
                    'amount' => (float) $rest->sum('amount'),
                    'programs' => (int) $rest->sum('programs'),
                    'beneficiaries' => (int) $rest->sum('beneficiaries'),
                    // the sectors inside "Other", for the tooltip
                    'items' => $rest->take(10)->map(fn(array $r): array => [
                        'name' => $r['name'],
                        'amount' => $r['amount'],
                        'pct' => $r['amount'] / $total * 100,
                    ])->values()->all(),
                    'more' => max(0, $rest->count() - 10),
                ];
            }

            return $summary + [
                'slices' => array_map(fn(array $s): array => $s + ['pct' => $s['amount'] / $total * 100], $slices),
            ];
        });
    }

    /** Call when programs change: every cached key includes this version, so they all expire at once. */
    public function clearCache(): void
    {
        Cache::add(self::VERSION_KEY, 1);
        Cache::increment(self::VERSION_KEY);
    }

    private function remember(string $key, int $ttlSeconds, \Closure $callback): mixed
    {
        $version = Cache::get(self::VERSION_KEY, 1);
        $tenant = function_exists('tenant') ? (tenant('id') ?? 'central') : 'central';

        return Cache::remember("dashboard.{$tenant}.{$version}.metrics-v2.{$key}", $ttlSeconds, $callback);
    }
}

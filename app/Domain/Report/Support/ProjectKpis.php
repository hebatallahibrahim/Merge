<?php

declare(strict_types=1);

namespace App\Domain\Report\Support;

use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Payment\Models\FinancialReconciliation;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\ProjectFollowUp;
use App\Domain\Project\Models\ProjectIssue;
use App\Domain\Project\Support\ProjectTimeline;
use App\Domain\Project\Support\WorkStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The nine KPIs the client defined on 19 November 2026 ("Master Record &
 * KPI Definitions"), worked out from the record for a period and an
 * optional country, partner, well type or owner.
 *
 * Each comes with what it was worked out from, as the workbook asks
 * ("show denominator", "define completed date"), so a figure can be
 * checked rather than taken on trust.
 */
final class ProjectKpis
{
    /**
     * @param  array{from?: ?string, to?: ?string, country_id?: ?int, implementer_id?: ?int, well_type_id?: ?int, owner_id?: ?int}  $filters
     */
    public function __construct(private array $filters = []) {}

    private function from(): Carbon
    {
        return Carbon::parse($this->filters['from'] ?? today()->subYear()->toDateString())->startOfDay();
    }

    private function to(): Carbon
    {
        return Carbon::parse($this->filters['to'] ?? today()->toDateString())->endOfDay();
    }

    /** Every well matching the filters, before the period is applied. */
    public function scope(): Builder
    {
        return Project::query()
            ->withWorkFacts()
            ->with(['projectOwner', 'donation'])
            ->when($this->filters['country_id'] ?? null, fn ($q, $v) => $q->where('country_id', $v))
            ->when($this->filters['implementer_id'] ?? null, fn ($q, $v) => $q->where('implementer_id', $v))
            ->when($this->filters['well_type_id'] ?? null, fn ($q, $v) => $q->where('well_type_id', $v))
            ->when($this->filters['owner_id'] ?? null, fn ($q, $v) => $q->where('project_owner_id', $v))
            // Welcome's year filter (the queues there follow the page's filters).
            ->when($this->filters['year'] ?? null, fn ($q, $v) => DashboardFilters::year($q, (int) $v));
    }

    /** Wells closed in the period: "completed" is the closing date. */
    private function closedInPeriod(): Builder
    {
        return $this->scope()->where('status', 'closed')->whereDate('closed_at', '>=', $this->from())->whereDate('closed_at', '<=', $this->to());
    }

    /** @return Collection<int, Project> */
    private function active(): Collection
    {
        return $this->scope()->whereNotIn('status', ['closed', 'cancelled'])->whereNull('archived_at')->get();
    }

    /**
     * @return list<array{key: string, label: string, value: string, basis: string}>
     */
    public function figures(): array
    {
        $all = $this->scope()->get();
        $active = $this->active();
        $closed = $this->closedInPeriod()->get();

        // On-time: closed in the period with a target to judge by.
        $judged = $closed->whereNotNull('closed_on_time');
        $onTime = $judged->where('closed_on_time', true)->count();

        // Cycle time: from the gift's arrival (the well's record) to completion.
        // Wells imported from earlier records are left out: their record was
        // made on the import day, after the work, so the time is meaningless.
        $cycles = $closed->filter(fn (Project $p): bool => $p->completed_at !== null && ! $p->isHistorical()
            && ! $p->completed_at->isBefore($p->created_at->startOfDay()))
            ->map(fn (Project $p): int => (int) $p->created_at->startOfDay()->diffInDays($p->completed_at));

        $overdue = $active->filter(fn (Project $p): bool => ProjectTimeline::isOverdue($p) || ProjectTimeline::nextActionOverdue($p));
        $onHold = $active->filter(fn (Project $p): bool => WorkStatus::of($p) === WorkStatus::OnHold);

        // Cost variance on reconciled wells in scope, latest reconciliation each.
        $variances = FinancialReconciliation::closed()->whereIn('project_id', $all->pluck('id'))
            ->orderByDesc('id')->get()->unique('project_id')
            ->map(fn (FinancialReconciliation $r): ?float => $r->figures['variance_share'] ?? null)
            ->filter(fn ($v): bool => $v !== null);

        // Operational at follow-up: visits in the period that assessed the well.
        $visits = ProjectFollowUp::whereIn('project_id', $all->pluck('id'))
            ->whereNotNull('operational_status')
            ->whereDate('visited_on', '>=', $this->from())->whereDate('visited_on', '<=', $this->to())
            ->get();
        $assessed = $visits->where('operational_status', '!=', 'no_response');
        $operational = $assessed->where('operational_status', 'operational')->count();
        $due = ProjectFollowUp::whereIn('project_id', $all->pluck('id'))
            ->whereDate('due_date', '>=', $this->from())->whereDate('due_date', '<=', $this->to())->count();

        $byStatus = $all->countBy(fn (Project $p): string => WorkStatus::of($p)->label())->sortKeys();
        $byStage = $all->countBy(fn (Project $p): string => $p->status->label());
        [$reportsOnTime, $reportsDue] = ReportCompliance::counts($all->pluck('id'), $this->from(), $this->to());
        $longestLate = $overdue->map(fn (Project $p): int => self::daysLate($p) ?? 0)->max();

        return [
            [
                'key' => 'total', 'label' => 'Total projects', 'value' => (string) $all->count(),
                'basis' => $byStatus->map(fn ($n, $s) => "{$s} {$n}")->implode(' · '),
                'chart' => ['type' => 'split', 'parts' => self::statusParts($all)],
            ],
            [
                'key' => 'completed', 'label' => 'Wells completed', 'value' => (string) $closed->count(),
                'basis' => 'closed between '.$this->from()->format('d M Y').' and '.$this->to()->format('d M Y'),
                'chart' => ['type' => 'columns', 'bars' => $this->completedOverTime($closed)],
            ],
            [
                'key' => 'on_time', 'label' => 'On-time completion rate', 'value' => self::share($onTime, $judged->count()),
                'basis' => "{$onTime} of {$judged->count()} closed wells that had a target date",
                'chart' => self::ring($onTime, $judged->count()),
            ],
            [
                'key' => 'cycle', 'label' => 'Average cycle time',
                'value' => $cycles->isEmpty() ? '—' : round($cycles->avg()).' days',
                'basis' => "gift received to completion, over {$cycles->count()} wells",
                'chart' => ['type' => 'bars', 'rows' => [
                    ['label' => 'Under 3 months', 'value' => $cycles->filter(fn (int $d): bool => $d < 91)->count(), 'colour' => '#34d399'],
                    ['label' => '3 to 6 months', 'value' => $cycles->filter(fn (int $d): bool => $d >= 91 && $d < 183)->count(), 'colour' => '#fbbf24'],
                    ['label' => '6 to 12 months', 'value' => $cycles->filter(fn (int $d): bool => $d >= 183 && $d < 366)->count(), 'colour' => '#fb923c'],
                    ['label' => 'Over a year', 'value' => $cycles->filter(fn (int $d): bool => $d >= 366)->count(), 'colour' => '#f87171'],
                ]],
            ],
            [
                'key' => 'overdue', 'label' => 'Overdue projects', 'value' => (string) $overdue->count(),
                'basis' => 'active wells past their stage target or next action date',
                'chart' => ['type' => 'alert', 'tone' => $overdue->isEmpty() ? 'good' : 'bad',
                    'text' => $overdue->isEmpty() ? 'Nothing overdue.' : "Longest {$longestLate} days late · ".self::share($overdue->count(), $active->count()).' of active wells'],
            ],
            [
                'key' => 'on_hold', 'label' => 'On-hold projects', 'value' => (string) $onHold->count(),
                'basis' => self::holdBreakdown($onHold),
                'chart' => ['type' => 'bars', 'rows' => self::holdRows($onHold)],
            ],
            [
                'key' => 'cost_variance', 'label' => 'Average cost variance',
                'value' => $variances->isEmpty() ? '—' : sprintf('%+.1f%%', $variances->avg() * 100),
                'basis' => "spent against budget, over {$variances->count()} reconciled wells",
                'chart' => ['type' => 'variance', 'points' => $variances->map(fn ($v): float => (float) $v)->values()->all(),
                    'limit' => (float) config('wms.variance_threshold', 0.10)],
            ],
            [
                'key' => 'reporting', 'label' => 'Reporting compliance', 'value' => ReportCompliance::rate($all->pluck('id'), $this->from(), $this->to()),
                'basis' => ReportCompliance::basis($all->pluck('id'), $this->from(), $this->to()),
                'chart' => self::ring($reportsOnTime, $reportsDue),
            ],
            [
                'key' => 'operational', 'label' => 'Operational wells rate', 'value' => self::share($operational, $assessed->count()),
                'basis' => "{$operational} of {$assessed->count()} visits that assessed the well; "
                    .($visits->count() - $assessed->count())." no response; {$due} visits were due in the period",
                'chart' => self::ring($operational, $assessed->count()),
            ],
            [
                'key' => 'by_stage', 'label' => 'Projects by stage', 'value' => (string) $byStage->count(),
                'basis' => $byStage->map(fn ($n, $s) => "{$s} {$n}")->implode(' · '),
                'chart' => ['type' => 'bars', 'rows' => self::stageRows($all)],
            ],
        ];
    }

    /**
     * Colours for the charts on the Performance page (client, 2 December
     * 2026: "drawings that explain more"). The stages run light to dark
     * as a well moves on, as on Welcome.
     */
    private const STATUS_COLOURS = [
        'in_progress' => '#60a5fa', 'pending_action' => '#fbbf24', 'pending_approval' => '#818cf8',
        'on_hold' => '#f87171', 'completed' => '#34d399', 'closed' => '#059669',
        'cancelled' => '#cbd5e1', 'archived' => '#a8a29e',
    ];

    private const STAGE_COLOURS = ['#fde68a', '#fcd34d', '#fbbf24', '#f59e0b', '#d97706', '#b45309', '#78350f', '#059669', '#cbd5e1'];

    /** @return array<string, string> stage value => colour, in the order wells move */
    public static function stageColours(): array
    {
        return collect(array_keys(WellReport::stages()))
            ->mapWithKeys(fn (string $stage, int $i): array => [$stage => self::STAGE_COLOURS[$i] ?? '#a8a29e'])
            ->all();
    }

    /** Days past the stage target or the next action's date, whichever is later; null when on time. */
    public static function daysLate(Project $project): ?int
    {
        $late = collect([
            ProjectTimeline::isOverdue($project) ? ProjectTimeline::targetDate($project) : null,
            ProjectTimeline::nextActionOverdue($project) ? $project->next_action_due : null,
        ])->filter()->map(fn (Carbon $date): int => (int) $date->copy()->startOfDay()->diffInDays(today()));

        return $late->isEmpty() ? null : $late->max();
    }

    /** @return list<array{label: string, value: int, colour: string}> */
    private static function statusParts(Collection $projects): array
    {
        $counts = $projects->countBy(fn (Project $p): string => WorkStatus::of($p)->value);

        return collect(self::STATUS_COLOURS)
            ->map(fn (string $colour, string $status): array => [
                'label' => WorkStatus::from($status)->label(), 'value' => (int) ($counts[$status] ?? 0), 'colour' => $colour,
            ])
            ->filter(fn (array $part): bool => $part['value'] > 0)
            ->values()->all();
    }

    /** @return list<array{label: string, value: int, colour: string}> every stage, in order, empty ones included */
    private static function stageRows(Collection $projects): array
    {
        $counts = $projects->countBy(fn (Project $p): string => $p->status::getMorphClass());
        $colours = self::stageColours();

        return collect(WellReport::stages())
            ->map(fn (string $label, string $stage): array => ['label' => $label, 'value' => (int) ($counts[$stage] ?? 0), 'colour' => $colours[$stage]])
            ->values()->all();
    }

    /** @return list<array{label: string, value: int, colour: string}> */
    private static function holdRows(Collection $held): array
    {
        if ($held->isEmpty()) {
            return [];
        }

        return ProjectIssue::whereIn('project_id', $held->pluck('id'))->holding()->get()
            ->countBy(fn (ProjectIssue $i): string => ProjectIssue::CATEGORIES[$i->category] ?? $i->category)
            ->sortDesc()
            ->map(fn (int $n, string $category): array => ['label' => $category, 'value' => $n, 'colour' => '#f87171'])
            ->values()->all();
    }

    /**
     * Wells closed in the period, month by month, or year by year when
     * the period runs past two years.
     *
     * @return list<array{label: string, value: int}>
     */
    private function completedOverTime(Collection $closed): array
    {
        $byYear = $this->from()->diffInMonths($this->to()) > 24;
        $key = fn (Carbon $date): string => $byYear ? $date->format('Y') : $date->format('Y-m');
        $counts = $closed->filter(fn (Project $p): bool => $p->closed_at !== null)
            ->countBy(fn (Project $p): string => $key(Carbon::parse($p->closed_at)));

        $bars = [];
        $cursor = $this->from()->copy()->startOfMonth();

        while ($cursor->lte($this->to())) {
            $bars[$key($cursor)] ??= [
                'label' => $byYear ? $cursor->format('Y') : $cursor->format('M'),
                'value' => (int) ($counts[$key($cursor)] ?? 0),
            ];
            $cursor->addMonth();
        }

        return array_values($bars);
    }

    /** @return array{type: string, percent: ?int, part: int, whole: int} */
    private static function ring(int $part, int $whole): array
    {
        return ['type' => 'ring', 'percent' => $whole === 0 ? null : (int) round($part / $whole * 100), 'part' => $part, 'whole' => $whole];
    }

    /**
     * The action queues: what someone has to deal with now (the
     * workbook's "overdue tasks, holds, pending approvals, missing
     * evidence, completed-not-closed, reports due").
     *
     * @return array<string, Collection<int, Project>>
     */
    public function queues(): array
    {
        $active = $this->active();

        return [
            'Overdue' => $active->filter(fn (Project $p): bool => ProjectTimeline::isOverdue($p) || ProjectTimeline::nextActionOverdue($p))->values(),
            'On Hold' => $active->filter(fn (Project $p): bool => WorkStatus::of($p) === WorkStatus::OnHold)->values(),
            'Pending approval' => $active->filter(fn (Project $p): bool => WorkStatus::of($p) === WorkStatus::PendingApproval)->values(),
            'Missing evidence' => $active->filter(fn (Project $p): bool => $p->engineeringStages()
                ->where('status', ProjectEngineeringStage::IN_PROGRESS)->get()
                ->contains(fn (ProjectEngineeringStage $s): bool => $s->missingDeliverables() !== []))->values(),
            'Completed, not closed' => $active->filter(fn (Project $p): bool => $p->status::getMorphClass() === 'inauguration')->values(),
            'Reports due' => ReportCompliance::projectsWithReportsDue($this->scope()),
        ];
    }

    private static function share(int $part, int $whole): string
    {
        return $whole === 0 ? '—' : round($part / $whole * 100).'%';
    }

    /** "permit 2 · funding 1": what is holding the wells. */
    private static function holdBreakdown(Collection $held): string
    {
        if ($held->isEmpty()) {
            return 'none';
        }

        return ProjectIssue::whereIn('project_id', $held->pluck('id'))->holding()->get()
            ->countBy(fn (ProjectIssue $i): string => ProjectIssue::CATEGORIES[$i->category] ?? $i->category)
            ->map(fn ($n, $c) => "{$c} {$n}")
            ->implode(' · ');
    }
}

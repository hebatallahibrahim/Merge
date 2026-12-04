<?php

namespace App\Crs\Filament\Resources\ProjectResource\Widgets;

use App\Crs\Enums\ProjectStatus;
use App\Crs\Models\Project;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

class ProjectOverview extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $currentYear = Carbon::now()->year; // Dynamically targets current year (2026)

        // 1. Base query for 2026 non-draft projects
        $projects2026Query = Project::notDraft()
            ->whereYear('start_date', $currentYear);

        // 2026 Total projects count
        $totalProjects2026 = (clone $projects2026Query)->count();

        // 2026 Ongoing projects count
        $ongoingProjects2026 = (clone $projects2026Query)
            ->where('status', ProjectStatus::Ongoing)
            ->count();

        // 2. 2026 Total individuals (Summing from pivot table nationality_project)
        // $projectIds2026 = (clone $projects2026Query)->pluck('id');

        // // Note: Replace 'individuals' below with your actual count column name in nationality_project 
        // // (e.g., 'count', 'quantity', or 'individuals')
        // $totalIndividuals2026 = DB::table('nationality_project')
        //     ->whereIn('project_id', $projectIds2026)
        //     ->sum('individuals');
        $totalIndividuals2026 = Project::notDraft()
            ->whereYear('start_date', $currentYear)
            ->join('nationality_project', 'crs_projects.id', '=', 'nationality_project.project_id')
            ->sum('nationality_project.individuals');

        // $totalIndividuals2026 = DB::table('nationality_project')
        //     ->join('crs_projects', 'nationality_project.project_id', '=', 'crs_projects.id')
        //     ->whereNull('crs_projects.deleted_at') // Respect soft deletes if applicable
        //     ->where('crs_projects.status', ProjectStatus::Draft) // Matches your notDraft() scope
        //     ->whereYear('crs_projects.start_date', $currentYear)
        //     ->sum('nationality_project.individuals');

        return [
            Stat::make("Total projects {$currentYear}", number_format($totalProjects2026))
                ->icon('heroicon-o-square-2-stack')
                ->description("Projects created in {$currentYear}")
                ->color('primary'),

            Stat::make("Total individuals {$currentYear}", number_format((int) $totalIndividuals2026))
                ->icon('heroicon-o-user-group')
                ->description("Total beneficiaries across nationalities in {$currentYear}")
                ->color('success'),

            Stat::make("Ongoing projects {$currentYear}", number_format($ongoingProjects2026))
                ->icon('heroicon-o-play-circle')
                ->description("All ongoing projects in {$currentYear}")
                ->color('warning'),
        ];
        // $now = Carbon::now();

        // // Active & Inactive Enum Definitions (Explicitly excluding Drafts)
        // $activeStatuses = [
        //     ProjectStatus::PreApproval,
        //     ProjectStatus::Planned,
        //     ProjectStatus::Ongoing,
        // ];

        // $inactiveStatuses = [
        //     ProjectStatus::Completed,
        //     ProjectStatus::Closed,
        //     ProjectStatus::Archived,
        //     ProjectStatus::PostHandoverFollowUp,
        // ];

        // // 1. Current counts in one query (drafts excluded, soft deletes respected).
        // $byStatus = Project::notDraft()
        //     ->selectRaw('status, COUNT(*) as n')
        //     ->groupBy('status')
        //     ->pluck('n', 'status');

        // $count = fn(array $statuses): int => (int) collect($statuses)->sum(fn(ProjectStatus $s) => $byStatus[$s->value] ?? 0);

        // $totalCurrent = (int) $byStatus->sum();
        // $activeCurrent = $count($activeStatuses);
        // $inactiveCurrent = $count($inactiveStatuses) + (int) ($byStatus[''] ?? 0); // empty status counted as inactive, as before

        // // 2. Total programs trend: projects created up to the end of each of the last 7 months.
        // //    This is exact because it only uses created_at.
        // $startOfWindow = $now->copy()->subMonths(6)->startOfMonth();
        // $before = Project::notDraft()->where('created_at', '<', $startOfWindow)->count();
        // $perMonth = Project::notDraft()
        //     ->where('created_at', '>=', $startOfWindow)
        //     ->get(['created_at'])
        //     ->countBy(fn(Project $p) => $p->created_at?->format('Y-m'));

        // $chart = [];
        // $running = $before;
        // for ($i = 6; $i >= 0; $i--) {
        //     $running += (int) ($perMonth[$now->copy()->subMonths($i)->format('Y-m')] ?? 0);
        //     $chart[] = $running;
        // }
        // $totalLastMonth = $chart[5];

        // $totalChange = $totalLastMonth === 0
        //     ? ($totalCurrent > 0 ? 100.0 : 0.0)
        //     : round((($totalCurrent - $totalLastMonth) / $totalLastMonth) * 100, 1);

        // // BUG-039: no status history is stored, so "vs last month" for Active / Inactive
        // // was computed from each project's CURRENT status and was wrong. Those cards now
        // // show their share of all programs instead of a month-on-month trend.
        // $share = fn(int $n): string => $totalCurrent > 0 ? round($n / $totalCurrent * 100) . '% of all programs' : '0% of all programs';

        // return [
        //     $this->buildStatWidget(
        //         label: 'Total programs',
        //         value: $totalCurrent,
        //         changePercentage: $totalChange,
        //         chartData: $chart,
        //         icon: 'heroicon-o-square-2-stack',
        //     ),

        //     Stat::make('Active programs', $activeCurrent)
        //         ->icon('heroicon-o-check-badge')
        //         ->description($share($activeCurrent))
        //         ->color('success'),

        //     Stat::make('Inactive programs', $inactiveCurrent)
        //         ->icon('heroicon-o-minus-circle')
        //         ->description($share($inactiveCurrent))
        //         ->color('gray'),
        // ];
    }

    /**
     * Builds a dynamic Stat instance with calculated trends, icons, colors, and charts.
     */
    private function buildStatWidget(
        string $label,
        int $value,
        float $changePercentage,
        array $chartData,
        string $icon,
        bool $invertColorLogic = false
    ): Stat {
        $isPositive = $changePercentage >= 0;
        $formattedPercentage = ($isPositive ? '+' : '') . $changePercentage . '% Vs Last Month';

        // Handle standard vs inverted color semantics (e.g., higher inactive counts = danger)
        $isSuccess = $invertColorLogic ? !$isPositive : $isPositive;

        $color = $isSuccess ? 'success' : 'danger';
        $descriptionIcon = $isPositive ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down';

        return Stat::make($label, $value)
            ->icon($icon)
            ->description($formattedPercentage)
            ->descriptionIcon($descriptionIcon)
            ->chart($chartData)
            ->color($color);
    }
}

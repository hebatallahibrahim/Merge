<?php

declare(strict_types=1);

namespace App\Domain\Report\Support;

use App\Domain\Project\Models\Project;
use App\Domain\Report\Models\ProjectReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The client's Reporting Compliance KPI: reports sent on time, out of
 * the reports that fell due in the period.
 */
final class ReportCompliance
{
    /** @param  Collection<int, int>  $projectIds */
    private static function due(Collection $projectIds, Carbon $from, Carbon $to): Collection
    {
        return ProjectReport::whereIn('project_id', $projectIds)
            ->whereIn('type', array_keys(ProjectReport::TYPES))
            ->whereDate('due_date', '>=', $from)->whereDate('due_date', '<=', $to)
            ->get();
    }

    private static function onTime(Collection $reports): int
    {
        return $reports->filter(fn (ProjectReport $r): bool => $r->isSent() && ! $r->sent_at->startOfDay()->isAfter($r->due_date))->count();
    }

    /** @param  Collection<int, int>  $projectIds */
    public static function rate(Collection $projectIds, Carbon $from, Carbon $to): string
    {
        $due = self::due($projectIds, $from, $to);

        return $due->isEmpty() ? '—' : round(self::onTime($due) / $due->count() * 100).'%';
    }

    /**
     * @param  Collection<int, int>  $projectIds
     * @return array{0: int, 1: int} sent on time, and due in the period
     */
    public static function counts(Collection $projectIds, Carbon $from, Carbon $to): array
    {
        $due = self::due($projectIds, $from, $to);

        return [self::onTime($due), $due->count()];
    }

    /** @param  Collection<int, int>  $projectIds */
    public static function basis(Collection $projectIds, Carbon $from, Carbon $to): string
    {
        $due = self::due($projectIds, $from, $to);

        return self::onTime($due)." of {$due->count()} reports due in the period were sent on time";
    }

    /** @return Collection<int, Project> wells with a report not yet sent and due within a week, or late */
    public static function projectsWithReportsDue(Builder $scope): Collection
    {
        $ids = ProjectReport::whereIn('type', array_keys(ProjectReport::TYPES))
            ->where('status', ProjectReport::DUE)
            ->whereDate('due_date', '<=', today()->addDays(7))
            ->pluck('project_id');

        return (clone $scope)->whereIn('id', $ids)->get();
    }
}

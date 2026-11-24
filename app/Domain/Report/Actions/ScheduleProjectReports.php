<?php

declare(strict_types=1);

namespace App\Domain\Report\Actions;

use App\Domain\Project\Models\Project;
use App\Domain\Report\Models\ProjectReport;

/**
 * Books the final project report and the donor impact report when a
 * well closes, each due a set number of days later (config/wms.php,
 * report_due_days). A well that already has one keeps it.
 */
final readonly class ScheduleProjectReports
{
    public function handle(Project $project): void
    {
        foreach ((array) config('wms.report_due_days', []) as $type => $days) {
            if (! array_key_exists($type, ProjectReport::TYPES) || $project->reports()->where('type', $type)->exists()) {
                continue;
            }

            $project->reports()->create([
                'type' => $type,
                'status' => ProjectReport::DUE,
                'due_date' => today()->addDays((int) $days)->toDateString(),
            ]);
        }
    }
}

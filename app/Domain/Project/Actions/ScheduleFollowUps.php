<?php

declare(strict_types=1);

namespace App\Domain\Project\Actions;

use App\Domain\Project\Models\Project;
use Illuminate\Support\Carbon;

/**
 * Books a closed well's post-handover visits, at the intervals in
 * config/wms.php (follow_up_months). The workbook suggests "3 or 6
 * months, policy-defined"; the policy is not set yet.
 *
 * Runs when a well closes, counting from its handover (completed) date.
 * A well that already has visits booked is left as it is.
 */
final readonly class ScheduleFollowUps
{
    public function handle(Project $project): void
    {
        if ($project->followUps()->exists()) {
            return;
        }

        $from = Carbon::parse($project->completed_at ?? $project->closed_at ?? today());

        foreach ((array) config('wms.follow_up_months', []) as $months) {
            $project->followUps()->create([
                'due_date' => $from->copy()->addMonthsNoOverflow((int) $months)->toDateString(),
            ]);
        }
    }
}

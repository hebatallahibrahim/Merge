<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\ProjectFollowUp;
use App\Domain\Project\Models\ProjectIssue;
use App\Domain\Project\Support\ProjectTimeline;
use App\Notifications\TeamNotifier;
use Illuminate\Console\Command;

/**
 * The daily due-soon and overdue alerts (the client's workbook of 19
 * November 2026, "Timeline & overdue escalation").
 *
 * Three things can be late: a well's current stage against its target
 * date, a well's named next action, and an issue against its target
 * resolution date. Each alert goes to whoever owns that thing, or to
 * Operations where nobody does.
 *
 * Runs once a day from the scheduler (routes/console.php), so a late item
 * is mentioned once a day until it is dealt with.
 */
final class DueAlerts extends Command
{
    protected $signature = 'wms:due-alerts';

    protected $description = 'Tell owners about stages, next actions and issues that are due soon or overdue';

    public function handle(TeamNotifier $notifier): int
    {
        $sent = 0;

        Project::query()
            ->withWorkFacts()
            ->whereNull('archived_at')
            ->whereNotIn('status', ['closed', 'cancelled'])
            ->with(['projectOwner', 'nextActionOwner'])
            ->chunkById(200, function ($projects) use ($notifier, &$sent) {
                foreach ($projects as $project) {
                    $target = ProjectTimeline::targetDate($project);

                    if ($target !== null && ProjectTimeline::isOverdue($project)) {
                        $notifier->dueAlert($project, "Stage overdue: {$project->project_id}",
                            "{$project->status->label()} was due on {$target->format('d M Y')}.", $project->projectOwner, overdue: true);
                        $sent++;
                    } elseif ($target !== null && ProjectTimeline::isDueSoon($project)) {
                        $notifier->dueAlert($project, "Stage due soon: {$project->project_id}",
                            "{$project->status->label()} is due on {$target->format('d M Y')}.", $project->projectOwner);
                        $sent++;
                    }

                    if (ProjectTimeline::nextActionOverdue($project)) {
                        $notifier->dueAlert($project, "Next action overdue: {$project->project_id}",
                            "{$project->next_action} was due on {$project->next_action_due->format('d M Y')}.",
                            $project->nextActionOwner ?? $project->projectOwner, overdue: true);
                        $sent++;
                    }
                }
            });

        ProjectIssue::query()
            ->unresolved()
            ->whereNotNull('target_date')
            ->whereDate('target_date', '<', today())
            ->whereHas('project', fn ($q) => $q->whereNull('archived_at'))
            ->with(['project.projectOwner', 'owner'])
            ->chunkById(200, function ($issues) use ($notifier, &$sent) {
                foreach ($issues as $issue) {
                    $notifier->dueAlert($issue->project, "Issue overdue: {$issue->reference}",
                        "{$issue->project->project_id}: due {$issue->target_date->format('d M Y')}. ".str($issue->description)->limit(100),
                        $issue->owner ?? $issue->project->projectOwner, overdue: true);
                    $sent++;
                }
            });

        // Post-handover visits still owed, on any well, archived or not.
        ProjectFollowUp::query()
            ->outstanding()
            ->whereDate('due_date', '<', today())
            ->with(['project.projectOwner'])
            ->chunkById(200, function ($followUps) use ($notifier, &$sent) {
                foreach ($followUps as $followUp) {
                    $notifier->dueAlert($followUp->project, "Follow-up visit overdue: {$followUp->project->project_id}",
                        "The post-handover visit was due on {$followUp->due_date->format('d M Y')}.",
                        $followUp->project->projectOwner, overdue: true);
                    $sent++;
                }
            });

        $this->info("{$sent} alert(s) sent.");

        return self::SUCCESS;
    }
}

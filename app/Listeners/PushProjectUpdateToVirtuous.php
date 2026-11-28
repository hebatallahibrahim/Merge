<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Integration\Contracts\VirtuousClient;
use App\Domain\Project\Events\ProjectStageAdvanced;
use App\Domain\Project\States\Closed;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Reports progress back to the CRM.
 *
 * The domain raises a stage-change event and knows nothing more. This is
 * the only place that knows the CRM exists, so removing the integration
 * means deleting one listener.
 */
class PushProjectUpdateToVirtuous implements ShouldQueue
{
    public int $tries = 3;

    /**
     * Queued only once the stage change is committed, so a move that is
     * rolled back (a contract that fails half way) never reaches the CRM.
     */
    public bool $afterCommit = true;

    public function __construct(private readonly VirtuousClient $client) {}

    /**
     * Sending to Virtuous is phase two (client decision, 23 November 2026):
     * nothing is queued unless config services.virtuous.push_enabled is on,
     * so a queue worker started on live has nothing held to send.
     */
    public function shouldQueue(ProjectStageAdvanced $event): bool
    {
        return (bool) config('services.virtuous.push_enabled');
    }

    public function handle(ProjectStageAdvanced $event): void
    {
        // Phase one goes live without Virtuous (client, 28 November 2026).
        // Live still holds 61 updates queued before the switch existed;
        // with the push off they finish here without reaching the CRM.
        if (! config('services.virtuous.push_enabled')) {
            return;
        }

        $project = $event->project;

        // Early stages tell Donor Care nothing useful yet.
        if (! $event->to->isReportableToVirtuous()) {
            return;
        }

        $crmProjectId = $project->donation?->virtuous_gift_id;

        if ($crmProjectId === null) {
            return;
        }

        try {
            $this->client->updateProject($crmProjectId, [
                'Well Status' => $event->to->crmLabel(),
                'Assigned Vendor' => $project->implementer?->name,
                'Actual Depth' => $project->actual_depth,
                'Completion Date' => $project->completed_at?->toDateString(),
            ]);

            // A task only on closure, so Donor Care is not pinged at
            // every intermediate step.
            if ($event->to instanceof Closed && $project->donation?->virtuous_contact_id) {
                $this->client->createTask(
                    contactId: $project->donation->virtuous_contact_id,
                    subject: "Well completed: {$project->project_id}",
                    description: $this->completionSummary($project),
                );
            }
        } catch (Throwable $e) {
            // A CRM failure must not roll back work that genuinely
            // happened in the field.
            Log::warning('Virtuous update failed', [
                'project' => $project->project_id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    private function completionSummary($project): string
    {
        return collect([
            "Project: {$project->project_id}",
            $project->country ? "Country: {$project->country->name}" : null,
            $project->village ? "Location: {$project->village}" : null,
            $project->actual_depth ? "Depth: {$project->actual_depth} m" : null,
            $project->completed_at ? "Completed: {$project->completed_at->format('d M Y')}" : null,
            $project->dedication ? "Dedication: {$project->dedication}" : null,
        ])->filter()->implode("\n");
    }
}

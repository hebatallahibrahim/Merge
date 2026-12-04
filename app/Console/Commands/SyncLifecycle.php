<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Lifecycle\Support\LifecycleTracker;
use App\Domain\Project\Models\Project;
use Illuminate\Console\Command;

/**
 * Works out the lifecycle (Phase → Sub-Phase → Step) of wells from what
 * is recorded. Run once after the lifecycle is installed, for the wells
 * that already exist; after that every change updates it by itself.
 *
 * --backfill gives no step a made-up start or completion time and writes
 * no history for what was already true.
 */
final class SyncLifecycle extends Command
{
    protected $signature = 'wms:lifecycle-sync {--project= : One project ID (e.g. P-IH-WSH-2026-00440)} {--backfill : First pass over existing wells} {--status= : Only wells in this stage (e.g. cancelled)}';

    protected $description = 'Bring the lifecycle phase, sub-phase and step of wells up to date';

    public function handle(LifecycleTracker $tracker): int
    {
        $query = Project::query()->when($this->option('project'), fn ($q, $id) => $q->where('project_id', $id))
            ->when($this->option('status'), fn ($q, $status) => $q->where('status', $status));
        $count = 0;

        $query->chunkById(100, function ($projects) use ($tracker, &$count): void {
            foreach ($projects as $project) {
                $tracker->sync($project, null, (bool) $this->option('backfill'));
                $count++;
            }
        });

        $this->info("{$count} project(s) brought up to date.");

        return self::SUCCESS;
    }
}

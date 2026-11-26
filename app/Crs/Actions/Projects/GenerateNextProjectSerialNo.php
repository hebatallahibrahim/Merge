<?php

namespace App\Crs\Actions\Projects;

use App\Crs\Models\Project;
use App\Crs\Support\ProjectSerialNo;

class GenerateNextProjectSerialNo
{
    /**
     * Next free serial for the year: highest existing number (including deleted
     * projects, so serials are never reused) + 1.
     *
     * The previous version also kept a static in-memory counter. In long-running
     * processes (queue workers, tests) it carried over and skipped numbers, and it
     * never protected against other processes anyway. Collisions between concurrent
     * saves are now handled by Project::save(), which retries with the next serial (BUG-050).
     */
    public function handle(?int $year = null): string
    {
        $year ??= (int) now()->format('Y');

        $max = Project::withTrashed()
            ->where('serial_no', 'like', "%.{$year}")
            ->pluck('serial_no')
            ->map(fn (string $serial) => ProjectSerialNo::number($serial))
            ->filter()
            ->max() ?? 0;

        return ($max + 1) . ".{$year}";
    }
}

<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Platform\Wells\RenumberClashingWells as Renumber;
use Illuminate\Console\Command;

/**
 * Renumbers wells whose number the CRS already used (one shared counter
 * since the merge). crs:import-dump runs it after loading the CRS.
 */
class RenumberClashingWells extends Command
{
    protected $signature = 'wells:renumber-shared';

    protected $description = 'Give a new number to wells whose number a CRS programme already holds';

    public function handle(Renumber $renumber): int
    {
        $changes = $renumber->handle();

        foreach ($changes as $old => $new) {
            $this->line("  {$old} is now {$new}");
        }

        $this->info(count($changes).' wells renumbered onto the shared counter');

        return self::SUCCESS;
    }
}

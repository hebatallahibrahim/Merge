<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Platform\Wells\LinkWellsToCrsProgrammes;
use Illuminate\Console\Command;

/**
 * Links unlinked wells to the CRS programme their code names (merge day 4).
 * Run once after the merge goes live; crs:import-dump runs it too.
 */
class LinkWellsToCrs extends Command
{
    protected $signature = 'wells:link-crs';

    protected $description = 'Link wells to the CRS programme their Project ID names';

    public function handle(LinkWellsToCrsProgrammes $link): int
    {
        $this->info($link->handle().' wells linked to their CRS programme');

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace App\Platform\Wells;

use App\Crs\Models\Project as Programme;
use App\Domain\Project\Models\Project;

/**
 * Links every unlinked well brought over from the CRS to the programme its
 * code names (see CrsLink for why only those).
 *
 * Only blank links are filled: a link someone set by hand in the wells
 * module is never replaced. Safe to run again after each CRS import.
 */
final readonly class LinkWellsToCrsProgrammes
{
    /** @return int  How many wells were linked. */
    public function handle(): int
    {
        // crs:import-dump --fresh empties the CRS tables with foreign keys
        // off, so a link can be left pointing at a programme that is gone.
        // Cleared first, so the well is linked again by its code below.
        Project::query()
            ->whereNotNull('crs_project_id')
            ->whereNotIn('crs_project_id', Programme::withTrashed()->select('id'))
            ->toBase()
            ->update(['crs_project_id' => null]);

        // About two thousand programmes: one lookup table beats a query per well.
        $programmes = Programme::query()
            ->whereNotNull('project_code')
            ->pluck('id', 'project_code');

        $linked = 0;

        Project::query()
            ->whereNull('crs_project_id')
            ->where('entry_source', CrsLink::LINKED_BY_CODE)
            ->where('project_id', 'like', 'P-%')
            ->select(['id', 'project_id'])
            ->chunkById(500, function ($wells) use ($programmes, &$linked): void {
                foreach ($wells as $well) {
                    $id = $programmes[CrsLink::programmeCodeFor($well->project_id) ?? ''] ?? null;

                    if ($id === null) {
                        continue;
                    }

                    // A plain query update, not save(): linking is housekeeping,
                    // not an edit to the well, so it stays out of the field-change
                    // log and leaves updated_at alone. (The merge dry run of 28
                    // November 2026 caught Eloquent's update() marking all 693
                    // live wells as edited on go-live day.)
                    Project::query()->whereKey($well->getKey())->toBase()->update(['crs_project_id' => $id]);
                    $linked++;
                }
            });

        return $linked;
    }
}

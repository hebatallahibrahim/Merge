<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Actions;

use App\Domain\Engineering\Models\EngineeringTemplate;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Project\Models\WellType;
use Illuminate\Support\Facades\DB;

/**
 * Takes a template off the list.
 *
 * One no project has used is deleted outright. One that projects follow
 * is only switched off: deleting it would strip their stages of the list
 * they were set up with, and some may already have evidence against it.
 * Either way no well type starts from it any more; those types fall back
 * to their own stage matrix.
 */
final readonly class RemoveEngineeringTemplate
{
    /** @return bool True when deleted, false when switched off because projects use it. */
    public function handle(EngineeringTemplate $template): bool
    {
        return DB::transaction(function () use ($template) {
            WellType::where('engineering_template_id', $template->getKey())
                ->update(['engineering_template_id' => null]);

            $inUse = $template->projects()->exists()
                || ProjectEngineeringStage::where('engineering_template_id', $template->getKey())->exists();

            if (! $inUse) {
                $template->delete();

                return true;
            }

            // Frees the name for a new template; the old one keeps its record.
            $template->update([
                'is_active' => false,
                'name' => "{$template->name} (removed ".now()->format('Y-m-d H:i').')',
            ]);

            return false;
        });
    }
}

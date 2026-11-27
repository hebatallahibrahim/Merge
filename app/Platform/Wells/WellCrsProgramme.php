<?php

declare(strict_types=1);

namespace App\Platform\Wells;

use App\Crs\Filament\Resources\ProjectResource as ProgrammeResource;
use App\Domain\Project\Models\Project as Well;
use App\Platform\Module;

/**
 * The CRS programme card on a well's page (merge day 4, mockup screen 6).
 */
final class WellCrsProgramme
{
    /**
     * @return array{code: ?string, title: string, award: ?float, status: ?string, wells: int, url: ?string}
     */
    public static function for(Well $well): array
    {
        $programme = $well->crsProgramme;
        $user = auth()->user();

        // Linked only for someone the CRS would let edit the programme, so
        // the link never ends on a 403.
        $canOpen = $programme !== null
            && $user !== null
            && $user->canOpen(Module::Crs)
            && $user->can('update', $programme);

        return [
            'code' => $programme?->project_code,
            'title' => (string) ($programme?->title ?? ''),
            'award' => $programme?->award_amount === null ? null : (float) $programme->award_amount,
            'status' => $programme?->status?->getLabel(),
            'wells' => $programme?->wells()->count() ?? 0,
            'url' => $canOpen ? ProgrammeResource::getUrl('edit', ['record' => $programme], panel: Module::Crs->value) : null,
        ];
    }
}

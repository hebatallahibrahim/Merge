<?php

declare(strict_types=1);

namespace App\Platform\Wells;

use App\Domain\Project\Models\Project;
use App\Domain\Project\Support\ProjectIdGenerator;
use App\Platform\ProgrammeNumbers;

/**
 * Gives a new number to each well the wells module numbered itself whose
 * running number the CRS had already given to another programme.
 *
 * Before the merge the two systems counted apart, so the wells module
 * issued P-IH-WSH-2026-00437 to 00439 while the CRS held
 * P-IH-HCR-2026-00437 and P-IH-EDU-2026-00438/00439. The client chose to
 * renumber those wells (28 November 2026) so one number names one thing.
 *
 * Wells brought over from the CRS keep their code: it is their
 * programme's. The change goes through the model, so the well's field
 * history records the old and new code.
 */
final readonly class RenumberClashingWells
{
    public function __construct(private ProjectIdGenerator $ids) {}

    /** @return array<string, string> old code => new code */
    public function handle(): array
    {
        $renumbered = [];

        Project::query()
            ->where('entry_source', '<>', CrsLink::LINKED_BY_CODE)
            ->where('project_id', 'like', 'P-__-___-____-_____%')
            ->orderBy('id')
            ->get()
            ->filter(fn (Project $well): bool => ProgrammeNumbers::heldElsewhere($well->project_id, $well->getKey()))
            ->each(function (Project $well) use (&$renumbered): void {
                $old = $well->project_id;
                $year = (int) substr((string) ProgrammeNumbers::base($old), 9, 4);

                $well->project_id = $this->ids->generate($year);
                $well->save();

                $renumbered[$old] = $well->project_id;
            });

        return $renumbered;
    }
}

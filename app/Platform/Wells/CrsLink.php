<?php

declare(strict_types=1);

namespace App\Platform\Wells;

use App\Crs\Models\Project as Programme;

/**
 * How a well's code names its CRS programme.
 *
 * The two systems share one coding format (client request). A well brought
 * over from the CRS keeps its programme's code; when a programme paid for
 * several wells they became CODE-1, CODE-2, ... (ImportCrsWellProjects).
 * So the programme code is the well code with any "-n" ending taken off.
 *
 * Only wells brought over from the CRS are linked by code. A well the wells
 * module numbered itself draws a fresh number from the counter it shares
 * with the CRS (ProgrammeNumbers), so its code names no programme. Those
 * are linked by hand, on the well.
 */
final class CrsLink
{
    /** The entry source of wells that kept their CRS code (ImportHistoricalProjects). */
    public const LINKED_BY_CODE = 'imported';

    private const WELL_CODE = '/^(P-[A-Z]{2}-[A-Z]{3}-\d{4}-\d{5})(?:-\d+)?$/';

    public static function programmeCodeFor(?string $wellCode): ?string
    {
        if ($wellCode === null || preg_match(self::WELL_CODE, trim($wellCode), $m) !== 1) {
            return null;
        }

        return $m[1];
    }

    public static function programmeIdFor(?string $wellCode): ?int
    {
        $code = self::programmeCodeFor($wellCode);

        if ($code === null) {
            return null;
        }

        $id = Programme::query()->where('project_code', $code)->value('id');

        return $id === null ? null : (int) $id;
    }
}

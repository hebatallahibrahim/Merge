<?php

declare(strict_types=1);

namespace App\Domain\Project\Support;

use App\Domain\Project\Models\Project;
use Illuminate\Support\Facades\DB;

/**
 * Builds the permanent project identifier in the CRS format:
 * P-{OFFICE}-{PROGRAM}-{YEAR}-{SEQUENCE}, e.g. P-IH-WSH-2026-00437.
 *
 * The client asked for one coding system across the CRS and the WMS, so
 * a well carries the same code in both. Every WMS well belongs to the
 * International Hub office (IH) and the WASH programme (WSH), so the
 * code no longer depends on the country and is issued once, at creation.
 *
 * The sequence is one running number per year, as in the CRS. Until the
 * WMS takes its numbers from the CRS itself (planned API), it continues
 * after the highest number already held here, which includes every code
 * imported from the CRS.
 */
final class ProjectIdGenerator
{
    public const OFFICE = 'IH';

    public const PROGRAM = 'WSH';

    public const PATTERN = '/^P-[A-Z]{2}-[A-Z]{3}-\d{4}-\d{5}$/';

    public static function isCrsCode(?string $code): bool
    {
        return is_string($code) && preg_match(self::PATTERN, $code) === 1;
    }

    public function generate(?int $year = null): string
    {
        $year ??= now()->year;

        // Locked so two gifts arriving together cannot take the same
        // sequence number.
        return DB::transaction(function () use ($year) {
            // "P-XX-XXX-2026-" is 14 characters; the five digits follow.
            // Wells sharing one CRS programme code end in -1, -2, ... and
            // still hold that programme's number, so they count too.
            $last = Project::where('project_id', 'like', "P-__-___-{$year}-_____%")
                ->lockForUpdate()
                ->max(DB::raw('SUBSTR(project_id, 15, 5)'));

            return sprintf('P-%s-%s-%d-%05d', self::OFFICE, self::PROGRAM, $year, ((int) $last) + 1);
        });
    }
}

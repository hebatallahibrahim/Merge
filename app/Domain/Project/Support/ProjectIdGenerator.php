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
            // Only five digits count: a hand-typed code such as
            // "P-PK-OLD-2026-X_TMP" fits the LIKE shape, and as text it
            // sorts above every number, so MAX read it as 0 and the
            // sequence restarted on codes already in use. Filtered here
            // rather than in SQL because SQLite and MySQL have no common
            // "is a number" test.
            $last = Project::where('project_id', 'like', "P-__-___-{$year}-_____%")
                ->lockForUpdate()
                ->pluck('project_id')
                ->map(fn (string $code): int => preg_match(
                    '/^P-[^-]{2}-[^-]{3}-'.$year.'-(\d{5})(?!\d)/',
                    $code,
                    $m,
                ) === 1 ? (int) $m[1] : 0)
                ->max() ?? 0;

            return sprintf('P-%s-%s-%d-%05d', self::OFFICE, self::PROGRAM, $year, $last + 1);
        });
    }
}

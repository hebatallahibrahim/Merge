<?php

declare(strict_types=1);

namespace App\Platform;

use Illuminate\Support\Facades\DB;

/**
 * The running number in a programme code, P-{OFFICE}-{PROGRAM}-{YEAR}-{NNNNN}.
 *
 * The client asked for one numbering system, as in the CRS: one running
 * number per year across every office and programme type. CRS programmes
 * (crs_projects.project_code) and wells (projects.project_id) now draw from
 * that same counter, so a number used by either is never issued again.
 * Before the merge each system counted on its own, and the wells module
 * gave out 00437 to 00439 for 2026 when the CRS already had them.
 *
 * Wells sharing a programme's code end in -1, -2, ... and still hold that
 * programme's number. Numbers of deleted rows count too: they are never
 * reused.
 */
final class ProgrammeNumbers
{
    public static function next(int|string $year): int
    {
        return DB::transaction(fn (): int => max(
            self::highest('crs_projects', 'project_code', (string) $year),
            self::highest('projects', 'project_id', (string) $year),
        ) + 1);
    }

    /**
     * Whether a well's or programme's number for the year is already held by
     * a code other than the given one (and its -n wells).
     */
    public static function heldElsewhere(string $code, ?int $ignoreWellId = null): bool
    {
        if (preg_match('/^(P-[^-]{2}-[^-]{3}-(\d{4})-(\d{5}))(?!\d)/', $code, $m) !== 1) {
            return false;
        }

        [, $base, $year, $number] = $m;
        $sameNumber = "P-__-___-{$year}-{$number}%";

        $programmes = DB::table('crs_projects')
            ->where('project_code', 'like', $sameNumber)
            ->where('project_code', '<>', $base)
            ->exists();

        $wells = DB::table('projects')
            ->where('project_id', 'like', $sameNumber)
            ->when($ignoreWellId, fn ($q) => $q->where('id', '<>', $ignoreWellId))
            ->pluck('project_id')
            ->contains(fn (string $other): bool => self::base($other) !== $base);

        return $programmes || $wells;
    }

    /** "P-IH-WSH-2026-00437" for "P-IH-WSH-2026-00437-2"; null for other shapes. */
    public static function base(?string $code): ?string
    {
        return is_string($code) && preg_match('/^(P-[^-]{2}-[^-]{3}-\d{4}-\d{5})(?!\d)/', $code, $m) === 1
            ? $m[1]
            : null;
    }

    private static function highest(string $table, string $column, string $year): int
    {
        // Parsed here rather than in SQL: a hand-typed code such as
        // "P-PK-OLD-2026-X_TMP" fits the LIKE shape, and SQLite and MySQL
        // share no "is a number" test.
        return DB::table($table)
            ->where($column, 'like', "P-__-___-{$year}-_____%")
            ->lockForUpdate()
            ->pluck($column)
            ->map(fn (string $code): int => preg_match(
                '/^P-[^-]{2}-[^-]{3}-'.$year.'-(\d{5})(?!\d)/',
                $code,
                $m,
            ) === 1 ? (int) $m[1] : 0)
            ->max() ?? 0;
    }
}

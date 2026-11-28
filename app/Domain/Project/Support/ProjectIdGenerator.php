<?php

declare(strict_types=1);

namespace App\Domain\Project\Support;

use App\Platform\ProgrammeNumbers;

/**
 * Builds the permanent project identifier in the CRS format:
 * P-{OFFICE}-{PROGRAM}-{YEAR}-{SEQUENCE}, e.g. P-IH-WSH-2026-00437.
 *
 * The client asked for one coding system across the CRS and the WMS, so
 * a well carries the same code in both. Every WMS well belongs to the
 * International Hub office (IH) and the WASH programme (WSH), so the
 * code no longer depends on the country and is issued once, at creation.
 *
 * The sequence is the one running number per year that the CRS keeps
 * across all its programmes, shared with the CRS since the merge (see
 * ProgrammeNumbers), so a well never takes a number a programme holds.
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

        return sprintf('P-%s-%s-%d-%05d', self::OFFICE, self::PROGRAM, $year, ProgrammeNumbers::next($year));
    }
}

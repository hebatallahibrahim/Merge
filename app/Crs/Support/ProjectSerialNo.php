<?php

namespace App\Crs\Support;

use RuntimeException;

/**
 * One place that knows what a project serial looks like.
 *
 * Canonical format:  "<number>.<year>"            e.g. "7.2026"
 * Sub-projects:      "<number>-<part>.<year>"     e.g. "38-1.2026"
 *
 * Excel mangles serials in several ways; normalize() undoes all of them:
 *   - "1-2026" typed in a cell becomes a real date (1 Jan 2026) shown as "1-2026"
 *     → arrives as the date number 46023 → "1.2026"
 *   - 140.2026 stored as a number arrives as 140.20260000000002 → "140.2026"
 *   - 7.2020 stored as a number arrives as 7.202 (trailing zero lost) → "7.2020"
 *   - "13-2026", "13.2026", " 13 - 2026 " as text → "13.2026"
 *   - "38-1-2026" → "38-1.2026"
 */
class ProjectSerialNo
{
    public const MIN_YEAR = 2000;
    public const MAX_YEAR = 2100;

    public static function normalize(mixed $value): ?string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return self::build((int) $value->format('n'), null, (int) $value->format('Y'));
        }

        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric(trim($value)))) {
            return self::fromNumber((float) $value, (string) $value);
        }

        $text = preg_replace('/\s+/', '', (string) $value);

        // 13-2026 | 13.2026 | 13/2026 | 38-1-2026 | 38-1.2026 | 38.1.2026
        if (preg_match('/^(\d+)(?:[-.\/](\d+))?[-.\/](\d{4})$/', $text, $m)) {
            return self::build((int) $m[1], $m[2] !== '' ? (int) $m[2] : null, (int) $m[3]);
        }

        throw new RuntimeException("Serial No. \"{$value}\" is not valid. Use number.year, e.g. 7.2026 (or 38-1.2026 for a sub-project).");
    }

    protected static function fromNumber(float $number, string $original): string
    {
        // Whole numbers between ~1954 and ~2119 as Excel dates: "1-2026" auto-converted to 1 Jan 2026.
        if (floor($number) === $number && $number >= 20000 && $number <= 80000) {
            $date = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($number);

            return self::build((int) $date->format('n'), null, (int) $date->format('Y'));
        }

        if (floor($number) === $number) {
            throw new RuntimeException("Serial No. \"{$original}\" has no year. Use number.year, e.g. " . (int) $number . '.2026');
        }

        // 140.20260000000002 → "140.2026", 7.202 → "7.2020"
        [$int, $decimals] = explode('.', number_format($number, 4, '.', ''));

        return self::build((int) $int, null, (int) $decimals);
    }

    protected static function build(int $number, ?int $part, int $year): string
    {
        if ($number < 1) {
            throw new RuntimeException('Serial No. number must be 1 or more.');
        }

        if ($year < self::MIN_YEAR || $year > self::MAX_YEAR) {
            throw new RuntimeException("Serial No. year {$year} looks wrong (expected " . self::MIN_YEAR . '–' . self::MAX_YEAR . ').');
        }

        return $number . ($part !== null ? "-{$part}" : '') . ".{$year}";
    }

    /**
     * Main number of a canonical serial: "38-1.2026" → 38, "7.2026" → 7.
     */
    public static function number(string $serial): ?int
    {
        return preg_match('/^(\d+)(?:-\d+)?\.\d{4}$/', $serial, $m) ? (int) $m[1] : null;
    }
}

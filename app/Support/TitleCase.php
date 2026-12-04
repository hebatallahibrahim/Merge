<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Labels, headings and buttons in Title Case (client, Finance review of
 * 4 December 2026: "make sure words start with capital letters").
 *
 * Short joining words stay small unless they open or close the label,
 * and words already written with capitals or digits (ID, PDF, CRS, 70%)
 * are left as they are.
 */
final class TitleCase
{
    private const SMALL = ['a', 'an', 'and', 'as', 'at', 'but', 'by', 'for', 'from', 'in', 'into', 'nor', 'of', 'on', 'or', 'per', 'the', 'to', 'vs', 'via', 'with'];

    private const UPPER = ['id' => 'ID', 'gps' => 'GPS', 'pdf' => 'PDF', 'crm' => 'CRM', 'kpi' => 'KPI', 'url' => 'URL', 'csv' => 'CSV', 'sms' => 'SMS', 'usd' => 'USD', 'mou' => 'MoU'];

    public static function of(string $text): string
    {
        $words = preg_split('/(\s+)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $real = array_keys(array_filter($words, fn (string $w): bool => $w !== '' && ! ctype_space($w)));
        $first = $real[0] ?? null;
        // A label ending in a space runs on into a name ("Email sent to "),
        // so its last word is not the end of the text.
        $last = preg_match('/\s$/', $text) ? null : (end($real) ?: null);

        foreach ($real as $i) {
            $words[$i] = implode('-', array_map(
                fn (string $part): string => self::word($part, $i === $first || $i === $last),
                explode('-', $words[$i]),
            ));
        }

        return implode('', $words);
    }

    private static function word(string $word, bool $edge): string
    {
        // Keep leading punctuation, e.g. "(optional)".
        if (! preg_match('/^([^\p{L}\d]*)(.*)$/u', $word, $m) || $m[2] === '') {
            return $word;
        }

        [$lead, $core] = [$m[1], $m[2]];
        $bare = strtolower(rtrim($core, '.,:;)?!%'));

        if (isset(self::UPPER[$bare])) {
            return $lead.self::UPPER[$bare].substr($core, strlen($bare));
        }

        // Already has capitals inside, or digits: written that way on purpose.
        // A unit in brackets, "(m)", stays as it is.
        if (preg_match('/\p{Lu}/u', mb_substr($core, 1)) || preg_match('/\d/', $core)
            || (str_starts_with($lead, '(') && mb_strlen($bare) <= 2)) {
            return $word;
        }

        // Joining words stay small, unless written with a capital on purpose.
        if (! $edge && in_array($bare, self::SMALL, true)) {
            return $word;
        }

        return $lead.mb_strtoupper(mb_substr($core, 0, 1)).mb_substr($core, 1);
    }
}

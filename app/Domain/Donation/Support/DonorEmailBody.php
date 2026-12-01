<?php

declare(strict_types=1);

namespace App\Domain\Donation\Support;

use Illuminate\Support\Str;

/**
 * The message of a donor email in its two forms. Send Email has a
 * formatting toolbar (the client's Donor Care design, Screen 03), so new
 * messages are HTML; messages written before it, and the templates, are
 * plain text. Each is turned into the other as needed, and HTML is always
 * cleaned before it goes out or is shown.
 */
final class DonorEmailBody
{
    public static function isHtml(?string $body): bool
    {
        return $body !== null && preg_match('/<(p|br|ul|ol|li|strong|em|a|h[1-6]|blockquote|div|span|u|s)\b/i', $body) === 1;
    }

    /** For the editor and the email's HTML part. */
    public static function toHtml(?string $body): string
    {
        $body = (string) $body;

        if (self::isHtml($body)) {
            return Str::sanitizeHtml($body);
        }

        // Plain text: a blank line starts a paragraph, a single break stays a break.
        return collect(preg_split("/\R{2,}/", trim($body)) ?: [])
            ->filter(fn (string $paragraph): bool => trim($paragraph) !== '')
            ->map(fn (string $paragraph): string => '<p>'.nl2br(e(trim($paragraph)), false).'</p>')
            ->implode('');
    }

    /** For the email's text part and the one-line preview in the history. */
    public static function toText(?string $body): string
    {
        $body = (string) $body;

        if (! self::isHtml($body)) {
            return $body;
        }

        $text = preg_replace(['/<br\s*\/?>/i', '/<\/(p|li|h[1-6]|blockquote|div)>/i', '/<li[^>]*>/i'], ["\n", "\n\n", '- '], $body);
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $text));
    }
}

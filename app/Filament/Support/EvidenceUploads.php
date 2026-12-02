<?php

declare(strict_types=1);

namespace App\Filament\Support;

/**
 * What may be uploaded as project evidence.
 *
 * Uploads land on the private disk and are served through the signed-in
 * route, but anything a browser would run (HTML, SVG, scripts, PHP) is
 * still refused here, by content and by file name. The list covers what the
 * partners actually send: reports, photographs (including iPhone HEIC),
 * site videos and spreadsheets.
 */
final class EvidenceUploads
{
    /** @var list<string> */
    public const ACCEPTED_TYPES = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/heic',
        'image/heif',
        'video/mp4',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'text/csv',
        // CSV content is usually detected as plain text on the server.
        'text/plain',
        'application/csv',
    ];

    /**
     * The file names that may be stored. The type check reads the content,
     * but the stored name keeps the uploader's extension, so a "text" file
     * named .html was accepted and could run in the browser of whoever
     * opened it (audit R-01, 2 December 2026).
     *
     * @var list<string>
     */
    public const EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'heic', 'heif', 'mp4', 'docx', 'xlsx', 'csv', 'txt'];

    /** Opened in the browser when downloaded; everything else is saved as a file. */
    public const INLINE_TYPES = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        // Not accepted any more, but older photos are still shown in reports.
        'gif' => 'image/gif',
        'mp4' => 'video/mp4',
    ];

    public static function extensionRule(): string
    {
        return 'extensions:'.implode(',', self::EXTENSIONS);
    }

    /**
     * Livewire refuses temporary uploads over 12 MB by default, so a
     * larger limit here would only promise something that never works.
     */
    public const MAX_KILOBYTES = 12288;
}

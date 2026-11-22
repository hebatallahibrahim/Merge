<?php

declare(strict_types=1);

namespace App\Filament\Support;

/**
 * What may be uploaded as project evidence.
 *
 * Uploads land on the public disk and are served straight back, so
 * anything a browser would run (HTML, SVG, scripts, PHP) is refused here
 * and again by storage/app/public/.htaccess. The list covers what the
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
     * Livewire refuses temporary uploads over 12 MB by default, so a
     * larger limit here would only promise something that never works.
     */
    public const MAX_KILOBYTES = 12288;
}

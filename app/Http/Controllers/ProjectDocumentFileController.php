<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Document\Models\ProjectDocument;
use App\Enums\PartnerPermission;
use App\Filament\Support\EvidenceUploads;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Hands out an uploaded document only to someone signed in who may see
 * the well's documents: the charity's staff, and a partner login on its
 * own well where its Documents permission is ticked.
 *
 * Uploads used to sit on the public disk, where anyone with the link
 * could open them (found in the review of 24 November 2026). New uploads
 * go to the private disk; older ones are read from the public disk until
 * `wms:secure-documents` has moved them.
 */
class ProjectDocumentFileController extends Controller
{
    public function __invoke(ProjectDocument $document): StreamedResponse
    {
        $project = $document->project;

        Gate::authorize('view', $project);
        Gate::authorize('viewTab', [$project, PartnerPermission::ViewDocuments]);

        abort_unless($document->source === ProjectDocument::SOURCE_UPLOAD && filled($document->file_path), 404);

        // Only PDFs, pictures and videos open in the browser, with their type
        // fixed by the server. Anything else, including a file stored before
        // the extension list existed, is handed over as a download, so it can
        // never run as a page on this site (audit R-01).
        $name = basename($document->file_path);
        $type = EvidenceUploads::INLINE_TYPES[strtolower(pathinfo($name, PATHINFO_EXTENSION))] ?? null;
        $headers = [
            'Content-Type' => $type ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'",
        ];

        foreach (['local', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($document->file_path)) {
                return Storage::disk($disk)->response($document->file_path, $name, $headers, $type !== null ? 'inline' : 'attachment');
            }
        }

        abort(404);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Document\Models\ProjectDocument;
use App\Enums\PartnerPermission;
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

        foreach (['local', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($document->file_path)) {
                return Storage::disk($disk)->response($document->file_path, basename($document->file_path));
            }
        }

        abort(404);
    }
}

<?php

namespace App\Crs\Http\Controllers;

use App\Crs\Models\CommentAttachment;
use App\Crs\Models\ProgramComment;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProgramCommentAttachmentController extends Controller
{
    public function preview(
        ProgramComment $comment,
        CommentAttachment $attachment,
        ?string $format = null,
    ): Response {
        $this->authorizeAttachment($comment, $attachment);
        $kind = $attachment->previewKind();
        abort_unless(in_array($kind, ['pdf', 'excel'], true) && ($format === null || $format === $kind), 404);

        return response()->view('crs.program-comments.attachment-preview', [
            'attachment' => $attachment,
            'kind' => $kind,
        ], 200, [
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function show(Request $request, ProgramComment $comment, CommentAttachment $attachment): StreamedResponse|BinaryFileResponse
    {
        $this->authorizeAttachment($comment, $attachment);

        $disk = Storage::disk($attachment->disk);
        $headers = [
            'Content-Type' => $attachment->mime_type ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];

        if ($request->boolean('preview')) {
            abort_unless(in_array($attachment->previewKind(), ['image', 'video', 'pdf'], true), 404);

            if (config("filesystems.disks.{$attachment->disk}.driver") === 'local') {
                // BinaryFileResponse supports the range requests browsers use when seeking in videos.
                return response()->file($disk->path($attachment->path), $headers)->setPrivate();
            }

            return $disk->response($attachment->path, $attachment->original_name, $headers);
        }

        return $disk->download(
            $attachment->path,
            $attachment->original_name,
            $headers,
        );
    }

    private function authorizeAttachment(ProgramComment $comment, CommentAttachment $attachment): void
    {
        abort_unless((int) $attachment->comment_id === (int) $comment->id, 404);
        abort_unless(auth()->user()?->can('view', $comment) ?? false, 403);
        abort_unless($attachment->existsOnDisk(), 404);
    }
}

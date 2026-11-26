<?php

namespace App\Crs\Services\ProgramDiscussion;

use App\Crs\Jobs\OptimizeCommentAttachment;
use App\Crs\Models\CommentAttachment;
use App\Crs\Models\ProgramComment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use Throwable;

class StoreCommentAttachments
{
    /**
     * @param  list<UploadedFile>  $uploads
     * @return list<CommentAttachment>
     */
    public function handle(ProgramComment $comment, array $uploads, int $retainedCount = 0): array
    {
        $maxCount = (int) config('program-discussion.max_attachments');
        $maxKb = (int) config('program-discussion.max_attachment_kilobytes');
        $allowedMimes = config('program-discussion.allowed_mimes');
        $allowedExtensions = config('program-discussion.allowed_extensions');

        if ($uploads !== [] && $retainedCount + count($uploads) > $maxCount) {
            throw ValidationException::withMessages([
                'uploads' => 'You may attach up to '.$maxCount.' files.',
            ]);
        }

        $files = [];

        foreach ($uploads as $index => $upload) {
            if (! $upload instanceof UploadedFile) {
                throw ValidationException::withMessages([
                    "uploads.{$index}" => 'Remove this file and attach it again.',
                ]);
            }

            try {
                $size = $upload->getSize();
                $extension = strtolower((string) $upload->getClientOriginalExtension());
                $mime = (string) $upload->getMimeType();
            } catch (FilesystemException $exception) {
                report($exception);

                throw ValidationException::withMessages([
                    "uploads.{$index}" => 'This upload is unavailable. Remove it and attach the file again.',
                ]);
            }

            if ($size > $maxKb * 1024) {
                throw ValidationException::withMessages([
                    "uploads.{$index}" => 'Each file must be '.$maxKb.' KB or smaller.',
                ]);
            }

            if (! in_array($extension, $allowedExtensions, true) || ! in_array($mime, $allowedMimes, true)) {
                throw ValidationException::withMessages([
                    "uploads.{$index}" => 'That file type is not allowed.',
                ]);
            }

            $dimensions = str_starts_with($mime, 'image/') ? (@getimagesize($upload->getRealPath()) ?: null) : null;
            $files[$index] = [$upload, $extension, $mime, $size, $dimensions];
        }

        $stored = [];
        $paths = [];
        $directory = 'program-discussions/'.$comment->program_id;

        try {
            foreach ($files as $index => [$upload, $extension, $mime, $size, $dimensions]) {
                $storedName = Str::uuid().'.'.$extension;
                $paths[] = $directory.'/'.$storedName;
                $path = $upload->storeAs($directory, $storedName, 'local');

                if ($path === false) {
                    throw ValidationException::withMessages([
                        "uploads.{$index}" => 'The file could not be stored.',
                    ]);
                }

                $stored[] = $comment->attachments()->create([
                    'disk' => 'local',
                    'path' => $path,
                    'original_name' => $upload->getClientOriginalName(),
                    'stored_name' => $storedName,
                    'mime_type' => $mime,
                    'size' => $size,
                    'width' => $dimensions[0] ?? null,
                    'height' => $dimensions[1] ?? null,
                ]);
            }

            foreach ($stored as $attachment) {
                if (OptimizeCommentAttachment::supports($attachment->mime_type, $attachment->size)) {
                    OptimizeCommentAttachment::dispatch($attachment->id)->afterCommit();
                }
            }
        } catch (Throwable $exception) {
            foreach ($paths as $path) {
                $this->deleteFile('local', $path);
            }

            throw $exception;
        }

        return $stored;
    }

    public function delete(CommentAttachment $attachment): void
    {
        Storage::disk($attachment->disk)->delete($attachment->path);
        $attachment->delete();
    }

    public function deleteFile(string $disk, string $path): void
    {
        try {
            Storage::disk($disk)->delete($path);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}

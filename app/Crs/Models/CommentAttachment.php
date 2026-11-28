<?php

namespace App\Crs\Models;

use Database\Factories\CommentAttachmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class CommentAttachment extends Model
{
    /** @use HasFactory<CommentAttachmentFactory> */
    use HasFactory;

    protected $fillable = [
        'comment_id',
        'disk',
        'path',
        'original_name',
        'stored_name',
        'mime_type',
        'size',
        'width',
        'height',
    ];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
        ];
    }

    public function comment(): BelongsTo
    {
        return $this->belongsTo(ProgramComment::class, 'comment_id');
    }

    public function isImage(): bool
    {
        return $this->previewKind() === 'image';
    }

    public function previewKind(): ?string
    {
        return match ($this->mime_type) {
            'image/jpeg', 'image/png', 'image/gif', 'image/webp' => 'image',
            'video/mp4', 'video/webm' => 'video',
            'application/pdf' => 'pdf',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'excel',
            default => null,
        };
    }

    public function previewUrl(): string
    {
        return $this->downloadUrl() . '?preview=1';
    }

    public function viewerUrl(?int $sheet = null): string
    {
        return route('program-comments.attachments.preview', [
            'comment' => $this->comment_id,
            'attachment' => $this->id,
            'sheet' => $sheet,
        ]);
    }

    public function downloadUrl(): string
    {
        return route('program-comments.attachments.show', [
            'comment' => $this->comment_id,
            'attachment' => $this->id,
        ]);
    }

    public function existsOnDisk(): bool
    {
        return Storage::disk($this->disk)->exists($this->path);
    }
}

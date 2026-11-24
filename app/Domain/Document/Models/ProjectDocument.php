<?php

declare(strict_types=1);

namespace App\Domain\Document\Models;

use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Project\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A document attached to a project: a link to something already stored
 * elsewhere, or a file uploaded here.
 */
class ProjectDocument extends Model
{
    public const SOURCE_LINK = 'link';

    public const SOURCE_UPLOAD = 'upload';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['document_date' => 'date'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function engineeringStage(): BelongsTo
    {
        return $this->belongsTo(ProjectEngineeringStage::class, 'engineering_stage_id');
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    /** Where to send someone who wants to open it, whichever kind it is. */
    public function openUrl(): ?string
    {
        if ($this->source === self::SOURCE_UPLOAD && $this->file_path) {
            // Behind the login: see ProjectDocumentFileController.
            return route('documents.file', $this);
        }

        return $this->url;
    }

    public function isLink(): bool
    {
        return $this->source === self::SOURCE_LINK;
    }
}

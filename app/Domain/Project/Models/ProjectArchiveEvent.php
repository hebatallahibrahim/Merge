<?php

declare(strict_types=1);

namespace App\Domain\Project\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a well's archive log: it was archived, or reopened, by
 * whom and why. Written once and never changed.
 */
class ProjectArchiveEvent extends Model
{
    public const ARCHIVED = 'archived';

    public const REOPENED = 'reopened';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'checklist' => 'array',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

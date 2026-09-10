<?php

declare(strict_types=1);

namespace App\Domain\Report\Models;

use App\Domain\Project\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Evidence submitted at an execution stage.
 *
 * Fields differ by report type, so the type-specific ones live in a JSON
 * payload rather than as forty mostly-null columns.
 */
class ProjectReport extends Model
{
    public const DRILLING = 'drilling';
    public const CONSTRUCTION = 'construction';
    public const INAUGURATION = 'inauguration';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'details' => 'array',
            'reported_at' => 'date',
            'depth' => 'decimal:2',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'media_received' => 'boolean',
            'is_approved' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}

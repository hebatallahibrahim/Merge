<?php

declare(strict_types=1);

namespace App\Domain\Project\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One scheduled post-handover visit to a well, and what it found.
 */
class ProjectFollowUp extends Model
{
    public const STATUSES = [
        'operational' => 'Operational',
        'partly_operational' => 'Partly operational',
        'not_operational' => 'Not operational',
        // Counted apart, as the KPI asks for the missing-response rate.
        'no_response' => 'No response / not assessed',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'visited_on' => 'date',
            'warranty_until' => 'date',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function isDone(): bool
    {
        return $this->operational_status !== null;
    }

    public function scopeOutstanding(Builder $query): Builder
    {
        return $query->whereNull('operational_status');
    }

    public function isOverdue(): bool
    {
        return ! $this->isDone() && $this->due_date->isBefore(today());
    }
}

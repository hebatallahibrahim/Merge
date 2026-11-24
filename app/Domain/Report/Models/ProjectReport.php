<?php

declare(strict_types=1);

namespace App\Domain\Report\Models;

use App\Domain\Project\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A report owed on a well: a progress report, the final project report,
 * or the donor impact report (the client's workbook of 19 November
 * 2026). Each has a due date and is marked sent, with to whom, so
 * reporting compliance can be measured.
 *
 * The drilling, construction and inauguration types were meant for stage
 * evidence, which is kept on the engineering stages instead; they stay
 * for the rows that may use them.
 */
class ProjectReport extends Model
{
    public const DRILLING = 'drilling';

    public const CONSTRUCTION = 'construction';

    public const INAUGURATION = 'inauguration';

    public const PROGRESS = 'progress';

    public const FINAL = 'final';

    public const DONOR_IMPACT = 'donor_impact';

    public const DUE = 'due';

    public const SENT = 'sent';

    /** The reports this screen deals in. */
    public const TYPES = [
        self::PROGRESS => 'Progress report',
        self::FINAL => 'Final project report',
        self::DONOR_IMPACT => 'Donor impact report',
    ];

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
            'due_date' => 'date',
            'sent_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? str((string) $this->type)->headline()->toString();
    }

    public function isSent(): bool
    {
        return $this->status === self::SENT;
    }

    public function isOverdue(): bool
    {
        return ! $this->isSent() && $this->due_date !== null && $this->due_date->isBefore(today());
    }

    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}

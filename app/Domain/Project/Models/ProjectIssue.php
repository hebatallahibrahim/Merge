<?php

declare(strict_types=1);

namespace App\Domain\Project\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry in a well's issues and blockers register.
 *
 * An issue is worked (owner, plan, escalation), resolved by whoever fixed
 * it, then verified by someone confirming it really is fixed. A blocking
 * issue holds the well until then (see IssueRegister::holdsProject()).
 */
class ProjectIssue extends Model
{
    public const OPEN = 'open';

    public const IN_PROGRESS = 'in_progress';

    public const WAITING = 'waiting';

    public const RESOLVED = 'resolved';

    public const CLOSED = 'closed';

    /** The workbook's categories, in its order. */
    public const CATEGORIES = [
        'funding' => 'Funding',
        'missing_documents' => 'Missing documents',
        'site_access' => 'Site / land access',
        'permit' => 'Permit',
        'partner_delay' => 'Partner / contractor delay',
        'technical_failure' => 'Technical failure',
        'water_quality' => 'Water quality',
        'construction' => 'Construction',
        'donor_restriction' => 'Donor restriction',
        'finance' => 'Finance',
        'other' => 'Other',
    ];

    /**
     * The workbook leaves the definitions "to be set"; these are only the
     * names, so the levels can be defined later without a change here.
     */
    public const PRIORITIES = [
        'low' => 'Low',
        'medium' => 'Medium',
        'high' => 'High',
        'critical' => 'Critical',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'blocks_progress' => 'boolean',
            'target_date' => 'date',
            'escalation_level' => 'integer',
            'escalated_at' => 'datetime',
            'resolved_at' => 'datetime',
            'verified_at' => 'datetime',
            'hold_lifted_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function escalatedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'escalated_to');
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /** Not yet resolved: someone still has work to do on it. */
    public function scopeUnresolved(Builder $query): Builder
    {
        return $query->whereIn('status', [self::OPEN, self::IN_PROGRESS, self::WAITING]);
    }

    /**
     * Holding its well: a blocker, not yet verified as fixed, and not
     * lifted by an exception. A resolved blocker still holds until someone
     * confirms the fix, as the workbook's "verify resolution & resume" asks.
     */
    public function scopeHolding(Builder $query): Builder
    {
        return $query->where('blocks_progress', true)
            ->whereNull('hold_lifted_at')
            ->where('status', '!=', self::CLOSED);
    }

    public function isUnresolved(): bool
    {
        return in_array($this->status, [self::OPEN, self::IN_PROGRESS, self::WAITING], true);
    }

    public function isHolding(): bool
    {
        return $this->blocks_progress && $this->hold_lifted_at === null && $this->status !== self::CLOSED;
    }

    /** Past its target date and still being worked. */
    public function isOverdue(): bool
    {
        return $this->isUnresolved() && $this->target_date !== null && $this->target_date->isBefore(today());
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::OPEN => 'Open',
            self::IN_PROGRESS => 'In progress',
            self::WAITING => 'Waiting',
            self::RESOLVED => 'Resolved, to verify',
            self::CLOSED => 'Closed',
            default => str((string) $this->status)->headline()->toString(),
        };
    }
}

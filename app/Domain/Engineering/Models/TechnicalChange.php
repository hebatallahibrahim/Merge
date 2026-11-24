<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Models;

use App\Domain\Project\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A change request on a well: a documented deviation from what was
 * approved, of any kind (the client's Change Request Template of 19
 * November 2026). It began as design changes only; those are now the
 * "design" type.
 *
 * The approved baseline stays the reference: this records what changed,
 * why, its impact and who decided, and an approved change that moves the
 * budget or a target date keeps the values it replaced (DecideChangeRequest).
 */
class TechnicalChange extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    /** The template's change types, in its order. */
    public const TYPES = [
        'site' => 'Site / location',
        'project_type' => 'Project type',
        'design' => 'Design / specification',
        'scope' => 'Scope',
        'cost' => 'Cost',
        'schedule' => 'Schedule',
        'partner' => 'Partner / contractor',
        'other' => 'Other',
    ];

    protected $guarded = [];

    protected static function booted(): void
    {
        // "Unique request number", from the row's own id.
        static::created(function (self $change) {
            if ($change->reference === null) {
                $change->forceFill(['reference' => sprintf('CR-%05d', $change->getKey())])->saveQuietly();
            }
        });
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->change_type] ?? str((string) $this->change_type)->headline()->toString();
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    protected function casts(): array
    {
        return [
            'is_major' => 'boolean',
            'cost_impact' => 'decimal:2',
            'schedule_impact_days' => 'integer',
            'baseline' => 'array',
            'requested_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function engineeringStage(): BelongsTo
    {
        return $this->belongsTo(ProjectEngineeringStage::class, 'engineering_stage_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}

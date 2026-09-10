<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Models;

use App\Domain\Project\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A documented deviation from the agreed specification.
 *
 * The contracted specification stays the reference; this records what
 * changed, why, and who approved it.
 */
class TechnicalChange extends Model
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_major' => 'boolean',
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

<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Models;

use App\Domain\Project\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectEngineeringStage extends Model
{
    public const PENDING = 'pending';
    public const IN_PROGRESS = 'in_progress';
    public const SUBMITTED = 'submitted';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';
    public const NOT_APPLICABLE = 'not_applicable';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'stage' => EngineeringStage::class,
            'is_approval_gate' => 'boolean',
            'is_recorded_outcome' => 'boolean',
            'started_at' => 'date',
            'completed_at' => 'date',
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

    public function submissions(): HasMany
    {
        return $this->hasMany(StageDeliverableSubmission::class, 'project_engineering_stage_id');
    }

    public function isSettled(): bool
    {
        return in_array($this->status, [self::APPROVED, self::NOT_APPLICABLE], true);
    }

    public function isRequired(): bool
    {
        return $this->requirement === WellTypeStage::REQUIRED;
    }

    public function isOptional(): bool
    {
        return $this->requirement === WellTypeStage::OPTIONAL;
    }

    /**
     * Whether this stage stops the project closing.
     *
     * Only the recorded outcomes do, and only because someone might
     * simply have forgotten to note them. It is a reminder, not a
     * verdict on whether the work was done properly.
     */
    public function blocksClosure(): bool
    {
        return $this->is_recorded_outcome
            && $this->requirement !== WellTypeStage::NOT_APPLICABLE
            && ! $this->isSettled();
    }

    /**
     * Whether every required deliverable has been submitted and
     * accepted.
     *
     * An optional stage carries no obligation, so nothing is checked.
     * Requirements are also filtered to the project type: a shallow well
     * is not asked for a pumping test it never had to do.
     */
    public function deliverablesComplete(): bool
    {
        if ($this->isOptional()) {
            return true;
        }

        $wellTypeId = $this->project?->well_type_id;

        $required = StageDeliverableDefinition::where('stage', $this->stage->value)
            ->where('is_required', true)
            ->where(fn ($q) => $q->whereNull('well_type_id')
                ->orWhere('well_type_id', $wellTypeId))
            ->get();

        foreach ($required as $definition) {
            $accepted = $this->submissions()
                ->where('definition_id', $definition->getKey())
                ->where('is_accepted', true)
                ->count();

            if ($accepted < $definition->minimum_count) {
                return false;
            }
        }

        return true;
    }
}

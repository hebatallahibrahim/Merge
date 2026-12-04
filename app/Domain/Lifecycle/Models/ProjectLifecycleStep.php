<?php

declare(strict_types=1);

namespace App\Domain\Lifecycle\Models;

use App\Domain\Lifecycle\Support\LifecyclePhase;
use App\Domain\Lifecycle\Support\LifecycleStep;
use App\Domain\Lifecycle\Support\LifecycleSubPhase;
use App\Domain\Lifecycle\Support\StepStatus;
use App\Domain\Lifecycle\Support\WaterWellSteps;
use App\Domain\Project\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One step of one well's lifecycle, kept by LifecycleTracker. Only a
 * manual step's tick (ticked_at, ticked_by) is set by a person; every
 * other column follows from the facts.
 */
class ProjectLifecycleStep extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => StepStatus::class,
            'sub_phase' => LifecycleSubPhase::class,
            'phase' => LifecyclePhase::class,
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'ticked_at' => 'datetime',
            'status_changed_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function tickedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ticked_by');
    }

    public function definition(): ?LifecycleStep
    {
        return WaterWellSteps::find($this->step);
    }

    /** Days spent on the step: from start to completion, or to now while it runs. */
    public function days(): ?int
    {
        if ($this->started_at === null) {
            return null;
        }

        return (int) $this->started_at->diffInDays($this->completed_at ?? now());
    }
}

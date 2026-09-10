<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StageDeliverableSubmission extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'is_accepted' => 'boolean',
            'reviewed_at' => 'datetime',
        ];
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(ProjectEngineeringStage::class, 'project_engineering_stage_id');
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(StageDeliverableDefinition::class, 'definition_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** On one project, an item required or optional where its template says otherwise. */
class StageItemOverride extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_required' => 'boolean'];
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(ProjectEngineeringStage::class, 'project_engineering_stage_id');
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(StageDeliverableDefinition::class, 'definition_id');
    }
}

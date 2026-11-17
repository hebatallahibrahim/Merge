<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One stage in a template: whether it applies, and what it asks for. */
class EngineeringTemplateStage extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['stage' => EngineeringStage::class];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(EngineeringTemplate::class, 'engineering_template_id');
    }

    /** What this stage asks for under this template, in place of the general list. */
    public function deliverables(): HasMany
    {
        return $this->hasMany(StageDeliverableDefinition::class)->orderBy('id');
    }
}

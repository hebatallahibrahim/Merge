<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Models;

use App\Domain\Project\Models\WellType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What must be submitted at a given stage: which documents, how many
 * photographs, which test results.
 *
 * Held as data rather than code so the list can be set and adjusted
 * without a deployment.
 */
class StageDeliverableDefinition extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'stage' => EngineeringStage::class,
            'is_required' => 'boolean',
            'is_provisional' => 'boolean',
            'minimum_count' => 'integer',
        ];
    }

    public function wellType(): BelongsTo
    {
        return $this->belongsTo(WellType::class);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Models;

use App\Domain\Project\Models\WellType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row of the type-by-stage matrix.
 */
class WellTypeStage extends Model
{
    public const REQUIRED = 'required';
    public const OPTIONAL = 'optional';
    public const NOT_APPLICABLE = 'not_applicable';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['stage' => EngineeringStage::class];
    }

    public function wellType(): BelongsTo
    {
        return $this->belongsTo(WellType::class);
    }

    /**
     * How a stage applies to a type.
     *
     * Defaults to required where the matrix says nothing, so a new stage
     * or a new type is not silently skipped.
     */
    public static function requirementFor(?WellType $type, EngineeringStage $stage): string
    {
        if ($type === null) {
            return self::REQUIRED;
        }

        return static::where('well_type_id', $type->getKey())
            ->where('stage', $stage->value)
            ->value('requirement') ?? self::REQUIRED;
    }
}

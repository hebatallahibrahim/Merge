<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Models;

use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Which of the seventeen stages a kind of well goes through, and what
 * each stage asks for: "Full well (all 17 stages)", "Small well (5 stages)".
 *
 * Each well type has a default template, which a new project starts
 * from. A project can switch to another while its stages are untouched.
 */
class EngineeringTemplate extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function stages(): HasMany
    {
        return $this->hasMany(EngineeringTemplateStage::class)->orderBy('sequence');
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /** The well types that start from this template. */
    public function wellTypes(): HasMany
    {
        return $this->hasMany(WellType::class);
    }

    /** How a stage applies under this template; a stage not listed does not. */
    public function requirementFor(EngineeringStage $stage): string
    {
        return $this->stages->firstWhere('stage', $stage)?->requirement
            ?? WellTypeStage::NOT_APPLICABLE;
    }

    /** "5 of 17 stages", "17 of 17 stages, 9 optional" */
    public function summary(): string
    {
        $applies = $this->stages->where('requirement', '!=', WellTypeStage::NOT_APPLICABLE)->count();
        $optional = $this->stages->where('requirement', WellTypeStage::OPTIONAL)->count();

        return "{$applies} of ".count(EngineeringStage::cases()).' stages'
            .($optional > 0 ? ", {$optional} optional" : '');
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Project\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Shallow well, artesian well, borehole, tank, distribution network and
 * so on, grouped into wells, trucks and other.
 *
 * The code is used in the project identifier: GHA-WL-2026-0001.
 */
class WellType extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function isWell(): bool
    {
        return $this->category === 'wells';
    }
}

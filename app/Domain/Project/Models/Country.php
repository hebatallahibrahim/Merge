<?php

declare(strict_types=1);

namespace App\Domain\Project\Models;

use App\Domain\Implementer\Models\Implementer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Country extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function implementers(): BelongsToMany
    {
        return $this->belongsToMany(
            Implementer::class,
            'country_implementer',
            'country_id',
            'implementer_id',
        )->withPivot('is_active')->withTimestamps();
    }

    public function regions(): HasMany
    {
        return $this->hasMany(Region::class);
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }
}

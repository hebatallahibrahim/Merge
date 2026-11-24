<?php

declare(strict_types=1);

namespace App\Domain\Project\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Once;

/**
 * How many days a project stage should take, in general or for one
 * country, one well type, or both (see ProjectTimeline).
 */
class StageDuration extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        // ProjectTimeline reads the list once per request; a change starts afresh.
        static::saved(fn () => Once::flush());
        static::deleted(fn () => Once::flush());
    }

    protected function casts(): array
    {
        return ['days' => 'integer'];
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function wellType(): BelongsTo
    {
        return $this->belongsTo(WellType::class);
    }
}

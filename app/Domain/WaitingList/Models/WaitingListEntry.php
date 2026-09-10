<?php

declare(strict_types=1);

namespace App\Domain\WaitingList\Models;

use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\WellType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The prioritised queue used when a donation names no country.
 *
 * Priority is held against agreed criteria rather than as an informal
 * list, so the reason a country was chosen can be shown later.
 */
class WaitingListEntry extends Model
{
    protected $table = 'waiting_list_entries';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'priority' => 'integer',
            'urgency' => 'integer',
            'is_ready' => 'boolean',
            'has_approved_implementer' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function wellType(): BelongsTo
    {
        return $this->belongsTo(WellType::class);
    }

    /**
     * The next country that should receive an unassigned donation.
     * Only entries that are ready and have an approved partner qualify.
     */
    public static function nextFor(?WellType $wellType = null): ?self
    {
        return static::query()
            ->where('is_active', true)
            ->where('is_ready', true)
            ->where('has_approved_implementer', true)
            ->when($wellType !== null, fn ($q) => $q
                ->where(fn ($w) => $w
                    ->where('well_type_id', $wellType->getKey())
                    ->orWhereNull('well_type_id')))
            ->orderBy('priority')
            ->orderByDesc('urgency')
            ->first();
    }
}

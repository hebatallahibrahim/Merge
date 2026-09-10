<?php

declare(strict_types=1);

namespace App\Domain\Sponsorship\Models;

use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\WellType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * One line in the donation form catalogue.
 *
 * Everything the system needs to turn an incoming gift into the right
 * kind of project hangs off this record.
 */
class SponsorshipItem extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'donor_price' => 'decimal:2',
            'creates_project' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function wellType(): BelongsTo
    {
        return $this->belongsTo(WellType::class);
    }

    public function countries(): BelongsToMany
    {
        return $this->belongsToMany(
            Country::class,
            'country_sponsorship_item',
            'sponsorship_item_id',
            'country_id',
        )->withTimestamps();
    }

    /**
     * True when the item names exactly one country, so a gift can be
     * placed without an operator choosing.
     */
    public function hasSingleCountry(): bool
    {
        return $this->countries()->count() === 1;
    }

    public function resolvesWellType(): bool
    {
        return $this->well_type_id !== null;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Project\Models;

use App\Domain\Implementer\Models\Implementer;
use App\Domain\Project\States\DonationReceived;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * An email asking the donor where their well should be built
 * (6 November 2026).
 *
 * The link in it works once, for 30 days, and only while the project is
 * still waiting for a country. After that the team assigns it as before.
 */
class LocationRequest extends Model
{
    public const VALID_DAYS = 30;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    /** Why the link can no longer be used, or null while it still can. */
    public function closedReason(): ?string
    {
        return match (true) {
            $this->used_at !== null => 'used',
            $this->expires_at->isPast() => 'expired',
            ! $this->project?->status instanceof DonationReceived => 'placed',
            default => null,
        };
    }

    /**
     * The countries the donor may pick: where an active partner can build,
     * narrowed to the countries the donated item names, if it names any.
     * A donor should not be able to choose a country nobody can build in.
     *
     * @return Collection<int, Country>
     */
    public function countries(): Collection
    {
        $itemCountries = $this->project?->donation?->sponsorshipItem?->countries()->pluck('countries.id') ?? collect();

        return Country::query()
            ->where('is_active', true)
            ->whereIn('id', Implementer::query()
                ->where('implementers.is_active', true)
                ->join('country_implementer', 'country_implementer.implementer_id', '=', 'implementers.id')
                ->where('country_implementer.is_active', true)
                ->select('country_implementer.country_id'))
            ->when($itemCountries->isNotEmpty(), fn ($q) => $q->whereIn('id', $itemCountries))
            ->orderBy('name')
            ->get();
    }
}

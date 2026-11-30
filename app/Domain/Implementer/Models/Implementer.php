<?php

declare(strict_types=1);

namespace App\Domain\Implementer\Models;

use App\Domain\Implementer\Support\PartnerCodes;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\Region;
use App\Domain\Project\Models\WellType;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A partner organisation that carries out drilling.
 *
 * Partners work across borders — ALDIAA Society covers Ghana, Benin,
 * Burkina Faso and Liberia — so countries are a relationship, not a
 * column.
 */
class Implementer extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function countries(): BelongsToMany
    {
        // Stated explicitly: the guess is wrong because these models
        // sit in different namespaces from each other.
        return $this->belongsToMany(
            Country::class,
            'country_implementer',
            'implementer_id',
            'country_id',
        )->withPivot('is_active')->withTimestamps();
    }

    public function prices(): HasMany
    {
        return $this->hasMany(ImplementerPrice::class);
    }

    /** The partner's own logins (6 November 2026). */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** The wells this partner has been assigned to build. */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function agreements(): HasMany
    {
        return $this->hasMany(ImplementerAgreement::class);
    }

    /**
     * Gives the partner its code (PRT-PAK-001) if it has none yet.
     *
     * Not on create: the code carries the partner's country, and the
     * countries are saved after the partner itself. Called once they are.
     */
    public function ensureCode(): void
    {
        if ($this->code !== null || ! $this->exists) {
            return;
        }

        $this->forceFill(['code' => app(PartnerCodes::class)->nextPartnerCode((int) $this->getKey())])->save();
    }

    public function worksIn(Country $country): bool
    {
        return $this->countries()
            ->whereKey($country->getKey())
            ->wherePivot('is_active', true)
            ->exists();
    }

    /**
     * The rate in force for this well type at this location, on a date.
     *
     * A region-specific rate wins over a country-wide one, so an
     * agreement can set a national default and override it per province.
     * Returns null when no agreement covers the request, which blocks
     * assignment rather than inventing a figure, as does a project with
     * no well type yet (gifts for items covering several types).
     *
     * Compared by date: the columns are dates and an agreement runs to the
     * end of its last day, but against a timestamp "2026-12-31" sorts
     * before "2026-12-31 11:00", so the rate lapsed at midnight.
     */
    public function currentPriceFor(
        ?WellType $wellType,
        Country $country,
        ?Region $region = null,
        ?CarbonInterface $on = null,
    ): ?ImplementerPrice {
        if ($wellType === null) {
            return null;
        }

        $day = ($on ?? now())->toDateString();

        return $this->prices()
            ->where('well_type_id', $wellType->getKey())
            ->where('country_id', $country->getKey())
            ->whereDate('valid_from', '<=', $day)
            ->whereDate('valid_to', '>=', $day)
            ->when(
                $region !== null,
                fn ($query) => $query->where(fn ($q) => $q
                    ->where('region_id', $region->getKey())
                    ->orWhereNull('region_id')),
                fn ($query) => $query->whereNull('region_id'),
            )
            // Region-specific rows sort first.
            ->orderByRaw('region_id IS NULL')
            ->first();
    }
}

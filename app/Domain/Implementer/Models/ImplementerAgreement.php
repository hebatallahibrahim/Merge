<?php

declare(strict_types=1);

namespace App\Domain\Implementer\Models;

use App\Domain\Contract\Models\Contract;
use App\Domain\Implementer\Support\PartnerCodes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A signed arrangement with a partner (an MoU, a framework agreement),
 * with its own code and term. The agreed rates under it share its dates.
 */
class ImplementerAgreement extends Model
{
    /** How far ahead the team is told an agreement needs renewing. */
    public const RENEWAL_NOTICE_MONTHS = 2;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'valid_from' => 'date',
            'valid_to' => 'date',
            'renewal_notified_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $agreement) {
            if ($agreement->code === null) {
                $agreement->implementer?->ensureCode();

                $agreement->code = app(PartnerCodes::class)->nextAgreementCode(
                    (int) $agreement->implementer_id,
                    $agreement->valid_from->toDateString(),
                );
            }
        });

        // Extended or renewed: the warning belongs to the old end date.
        static::updating(function (self $agreement) {
            if ($agreement->isDirty('valid_to')) {
                $agreement->renewal_notified_at = null;
            }
        });

        // The rates under an agreement run for exactly its term. The price
        // lookup reads the dates from each rate, so they are kept in step.
        static::updated(function (self $agreement) {
            if ($agreement->wasChanged(['valid_from', 'valid_to', 'title'])) {
                $agreement->prices()->update([
                    'valid_from' => $agreement->valid_from->toDateString(),
                    'valid_to' => $agreement->valid_to->toDateString(),
                    'agreement_reference' => $agreement->title,
                ]);
            }
        });
    }

    public function implementer(): BelongsTo
    {
        return $this->belongsTo(Implementer::class);
    }

    public function prices(): HasMany
    {
        return $this->hasMany(ImplementerPrice::class, 'agreement_id');
    }

    /**
     * The wells' agreements made under this one: those priced from one of
     * its rates, and those with no rate on record that were signed (or
     * drawn up) during its term.
     *
     * @return Builder<Contract>
     */
    public function contracts(): Builder
    {
        return Contract::query()
            ->where('implementer_id', $this->implementer_id)
            ->where(fn (Builder $q) => $q
                ->whereIn('source_price_id', $this->prices()->select('id'))
                ->orWhere(fn (Builder $q) => $q
                    ->whereNull('source_price_id')
                    ->whereRaw('date(coalesce(signed_at, created_at)) between ? and ?', [
                        $this->valid_from->toDateString(),
                        $this->valid_to->toDateString(),
                    ])));
    }

    public function hasSignedCopy(): bool
    {
        return filled($this->signed_file_path);
    }

    public function isExpired(): bool
    {
        return $this->valid_to->endOfDay()->isPast();
    }

    /** Inside the renewal window and not yet over. */
    public function isDueForRenewal(): bool
    {
        return ! $this->isExpired()
            && $this->valid_to->lte(today()->addMonthsNoOverflow(self::RENEWAL_NOTICE_MONTHS));
    }

    /** "AGR-PAK-001-2026-01 · MoU HIN-PAK Water Access 2026" */
    public function displayName(): string
    {
        return $this->title ? "{$this->code} · {$this->title}" : $this->code;
    }
}

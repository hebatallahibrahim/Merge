<?php

declare(strict_types=1);

namespace App\Domain\Contract\Models;

use App\Domain\Implementer\Models\Implementer;
use App\Domain\Implementer\Models\ImplementerAgreement;
use App\Domain\Implementer\Models\ImplementerPrice;
use App\Domain\Project\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The agreement for one project.
 *
 * The contracted price is a copy taken at signing, never a lookup into
 * the current rate. Base prices are adjusted during the year; a project
 * already contracted must keep the figure it was agreed at.
 */
class Contract extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'contracted_price' => 'decimal:2',
            'expected_delivery' => 'date',
            'signed_at' => 'date',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'accepted_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function implementer(): BelongsTo
    {
        return $this->belongsTo(Implementer::class);
    }

    /** Recorded for audit only. Nothing reads the live rate afterwards. */
    public function sourcePrice(): BelongsTo
    {
        return $this->belongsTo(ImplementerPrice::class, 'source_price_id');
    }

    /**
     * The partner's annual agreement this well's agreement falls under
     * (client, 3 December 2026: both kinds are kept). The one whose rate
     * priced it; failing that, the one in force when it was signed.
     */
    public function annualAgreement(): ?ImplementerAgreement
    {
        if ($this->sourcePrice?->agreement !== null) {
            return $this->sourcePrice->agreement;
        }

        $on = ($this->signed_at ?? $this->created_at ?? now())->toDateString();

        return ImplementerAgreement::query()
            ->where('implementer_id', $this->implementer_id)
            ->whereDate('valid_from', '<=', $on)
            ->whereDate('valid_to', '>=', $on)
            ->orderByDesc('valid_from')
            ->first();
    }

    public function signedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by');
    }

    public function isSigned(): bool
    {
        return $this->signed_at !== null;
    }

    public function acceptedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by');
    }

    /** The partner has accepted the terms online (6 November 2026). */
    public function isAccepted(): bool
    {
        return $this->accepted_at !== null;
    }

    /** Days of work, both ends counted, once the term is set. */
    public function durationDays(): ?int
    {
        return $this->starts_on !== null && $this->ends_on !== null
            ? (int) $this->starts_on->diffInDays($this->ends_on) + 1
            : null;
    }

    /**
     * What the partner is asked to accept. An agreement missing any of
     * these would bind it to nothing in particular.
     *
     * @return list<string>
     */
    public function missingTerms(): array
    {
        return array_keys(array_filter([
            'Specifications' => blank($this->specifications),
            'Start date' => $this->starts_on === null,
            'End date' => $this->ends_on === null,
        ]));
    }
}

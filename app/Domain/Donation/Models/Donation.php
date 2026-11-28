<?php

declare(strict_types=1);

namespace App\Domain\Donation\Models;

use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Sponsorship\Models\SponsorshipItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A gift from a donor.
 *
 * Deliberately not the same record as a project. A donor giving for five
 * wells produces one donation and five independent projects, each with
 * its own country, partner, contract and reports.
 */
class Donation extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'quantity' => 'integer',
            'is_recurring' => 'boolean',
            'received_at' => 'datetime',
            'communication_status' => CommunicationStatus::class,
        ];
    }

    /** Donor Care's emails and notes, newest first. */
    public function communications(): HasMany
    {
        return $this->hasMany(DonorCommunication::class)->latest('occurred_at')->latest('id');
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function sponsorshipItem(): BelongsTo
    {
        return $this->belongsTo(SponsorshipItem::class);
    }

    public function preferredCountry(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'preferred_country_id');
    }

    /** How much of this gift is attributable to each project it funds. */
    public function amountPerProject(): float
    {
        return $this->quantity > 0
            ? (float) $this->amount / $this->quantity
            : (float) $this->amount;
    }
}

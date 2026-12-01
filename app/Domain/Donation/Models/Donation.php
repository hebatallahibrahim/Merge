<?php

declare(strict_types=1);

namespace App\Domain\Donation\Models;

use App\Domain\Document\Models\ProjectDocument;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Sponsorship\Models\SponsorshipItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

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
            'next_follow_up_on' => 'date',
        ];
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /** The documents filed on this gift's wells, for the donation page's Documents tab. */
    public function documents(): HasManyThrough
    {
        return $this->hasManyThrough(ProjectDocument::class, Project::class);
    }

    public function sponsorshipItem(): BelongsTo
    {
        return $this->belongsTo(SponsorshipItem::class);
    }

    public function preferredCountry(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'preferred_country_id');
    }

    /** Emails, calls and notes with the donor about this gift, newest first. */
    public function communications(): HasMany
    {
        return $this->hasMany(DonorCommunication::class)->latest('occurred_at')->latest('id');
    }

    /**
     * The same donor's other gifts. Matched on the CRM contact, or failing
     * that the email address: names are too often shared to go by.
     *
     * @return Collection<int, self>
     */
    public function relatedDonations(): Collection
    {
        if ($this->virtuous_contact_id === null && blank($this->donor_email)) {
            return new Collection;
        }

        return self::query()
            ->whereKeyNot($this->getKey())
            ->where(function (Builder $q): void {
                if ($this->virtuous_contact_id !== null) {
                    $q->orWhere('virtuous_contact_id', $this->virtuous_contact_id);
                }
                if (filled($this->donor_email)) {
                    $q->orWhere('donor_email', $this->donor_email);
                }
            })
            ->orderByDesc('received_at')
            ->get();
    }

    /** How much of this gift is attributable to each project it funds. */
    public function amountPerProject(): float
    {
        return $this->quantity > 0
            ? (float) $this->amount / $this->quantity
            : (float) $this->amount;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Implementer\Models;

use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Region;
use App\Domain\Project\Models\WellType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

class ImplementerPrice extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'valid_from' => 'date',
            'valid_to' => 'date',
        ];
    }

    /**
     * Every rate sits under an agreement and runs for its term.
     *
     * A rate entered under an agreement takes the agreement's dates. One
     * entered the old way, with its own dates and wording (the reference
     * seeder, older scripts), is filed under the matching agreement, which
     * is opened if it does not exist yet, so nothing is left uncoded.
     */
    protected static function booted(): void
    {
        static::saving(function (self $price) {
            if ($price->agreement_id === null) {
                if ($price->valid_from === null || $price->valid_to === null) {
                    throw new InvalidArgumentException('An agreed rate needs an agreement, or its own start and end dates.');
                }

                $from = $price->valid_from->toDateString();
                $to = $price->valid_to->toDateString();

                // By date: how a date column is stored differs between
                // SQLite and MySQL, so an exact match could miss.
                $agreement = ImplementerAgreement::where('implementer_id', $price->implementer_id)
                    ->where('title', $price->agreement_reference)
                    ->whereDate('valid_from', $from)
                    ->whereDate('valid_to', $to)
                    ->first();

                $price->agreement_id = ($agreement ?? ImplementerAgreement::create([
                    'implementer_id' => $price->implementer_id,
                    'title' => $price->agreement_reference,
                    'valid_from' => $from,
                    'valid_to' => $to,
                ]))->getKey();

                return;
            }

            // Read fresh: a loaded relation is not reset when the key
            // changes, and would hand over the old agreement's term.
            $agreement = ImplementerAgreement::findOrFail($price->agreement_id);

            if ((int) $agreement->implementer_id !== (int) $price->implementer_id) {
                throw new InvalidArgumentException('That agreement belongs to another partner.');
            }

            $price->setRelation('agreement', $agreement);
            $price->valid_from = $agreement->valid_from;
            $price->valid_to = $agreement->valid_to;
            $price->agreement_reference = $agreement->title;
        });
    }

    public function implementer(): BelongsTo
    {
        return $this->belongsTo(Implementer::class);
    }

    public function agreement(): BelongsTo
    {
        return $this->belongsTo(ImplementerAgreement::class, 'agreement_id');
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function wellType(): BelongsTo
    {
        return $this->belongsTo(WellType::class);
    }
}

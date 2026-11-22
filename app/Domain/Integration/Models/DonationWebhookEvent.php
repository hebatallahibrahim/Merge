<?php

declare(strict_types=1);

namespace App\Domain\Integration\Models;

use Illuminate\Database\Eloquent\Model;

/** One delivery from a donation form provider, kept as it arrived. */
class DonationWebhookEvent extends Model
{
    protected $guarded = [];

    protected $casts = [
        'payload' => 'array',
        'headers' => 'array',
        'processed_at' => 'datetime',
    ];
}

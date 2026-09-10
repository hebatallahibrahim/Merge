<?php

declare(strict_types=1);

namespace App\Domain\Contract\Models;

use App\Domain\Implementer\Models\Implementer;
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

    public function signedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by');
    }

    public function isSigned(): bool
    {
        return $this->signed_at !== null;
    }
}

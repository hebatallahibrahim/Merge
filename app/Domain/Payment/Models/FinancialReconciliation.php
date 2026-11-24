<?php

declare(strict_types=1);

namespace App\Domain\Payment\Models;

use App\Domain\Project\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A well's final financial reconciliation, signed by Finance, with the
 * figures frozen as they stood.
 */
class FinancialReconciliation extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'figures' => 'array',
            'reconciled_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function reconciledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reconciled_by');
    }
}

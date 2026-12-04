<?php

declare(strict_types=1);

namespace App\Domain\Payment\Models;

use App\Domain\Payment\Support\ReconciliationStatus;
use App\Domain\Project\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A well's final financial reconciliation, with the figures frozen as they
 * stood when it was submitted. Prepared by one person in Finance and
 * approved by another (client, 4 December 2026); `reconciled_by` is the
 * one who prepared it.
 */
class FinancialReconciliation extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'figures' => 'array',
            'status' => ReconciliationStatus::class,
            'reconciled_at' => 'datetime',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    /** @param  Builder<self>  $query */
    public function scopeClosed(Builder $query): void
    {
        $query->where('status', ReconciliationStatus::Reconciled->value);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** Who prepared it. */
    public function reconciledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reconciled_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}

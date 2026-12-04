<?php

declare(strict_types=1);

namespace App\Domain\Payment\Models;

use App\Domain\Donation\Models\Donation;
use App\Domain\Project\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectPayment extends Model
{
    public const DIRECTION_IN = 'funding_in';

    public const DIRECTION_OUT = 'installment_out';

    /** Any other cost recorded against the well (the workbook's "expenses"). */
    public const DIRECTION_EXPENSE = 'expense_out';

    public const EXPENSE_CATEGORIES = [
        'transport' => 'Transport',
        'testing' => 'Tests and Laboratory',
        'permits' => 'Permits and Fees',
        'materials' => 'Materials',
        'supervision' => 'Supervision',
        'inauguration' => 'Inauguration',
        'other' => 'Other',
    ];

    /**
     * An adjustment to funds received (client, 4 December 2026). A
     * correction fixes a recording error; a refund is money returned to the
     * donor, a financial movement of its own. Both leave the original row.
     */
    public const ADJUSTMENT_CORRECTION = 'correction';

    public const ADJUSTMENT_REFUND = 'refund';

    public const ADJUSTMENT_TYPES = [
        self::ADJUSTMENT_CORRECTION => 'Correction',
        self::ADJUSTMENT_REFUND => 'Refund',
    ];

    /** Partner payments other than a set share of the contract. */
    public const INSTALLMENT_CUSTOM = 'custom';

    public const INSTALLMENT_OPTIONS = [
        70 => 'First Installment (70%)',
        30 => 'Final Installment (30%)',
        100 => 'Full Amount (100%)',
        self::INSTALLMENT_CUSTOM => 'Custom Amount',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'occurred_at' => 'date'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function donation(): BelongsTo
    {
        return $this->belongsTo(Donation::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** What the row is, in the client's words. */
    public function kindLabel(): string
    {
        return match (true) {
            $this->direction === self::DIRECTION_OUT => 'Partner Payment',
            $this->direction === self::DIRECTION_EXPENSE => 'Expense',
            $this->adjustment_type === self::ADJUSTMENT_REFUND => 'Refund to Donor',
            $this->adjustment_type === self::ADJUSTMENT_CORRECTION => 'Correction',
            default => 'Donor Funds Received',
        };
    }
}

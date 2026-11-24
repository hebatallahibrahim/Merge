<?php

declare(strict_types=1);

namespace App\Domain\Payment\Models;

use App\Domain\Donation\Models\Donation;
use App\Domain\Project\Models\Project;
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
        'testing' => 'Tests and laboratory',
        'permits' => 'Permits and fees',
        'materials' => 'Materials',
        'supervision' => 'Supervision',
        'inauguration' => 'Inauguration',
        'other' => 'Other',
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
}

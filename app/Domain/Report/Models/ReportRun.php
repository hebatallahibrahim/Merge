<?php

declare(strict_types=1);

namespace App\Domain\Report\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One report someone ran: what they asked for and how many wells it
 * found ("Reports history", as in the CRS). Kept as a log, never edited.
 */
class ReportRun extends Model
{
    protected $fillable = ['user_id', 'report_preset_id', 'title', 'filters', 'columns', 'results_count'];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'columns' => 'array',
            'results_count' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function preset(): BelongsTo
    {
        return $this->belongsTo(ReportPreset::class, 'report_preset_id');
    }
}

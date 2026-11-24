<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Models;

use App\Domain\Engineering\Support\FieldFormCatalogue;
use App\Domain\Project\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One completed engineering field form (E01 to E18) for a well.
 *
 * What it asks comes from FieldFormCatalogue; this holds the answers and
 * who recorded and checked them.
 */
class FieldFormRecord extends Model
{
    /** Being filled in; nobody is asked to look at it yet. */
    public const DRAFT = 'draft';

    /** Handed in and waiting for its second signature. */
    public const SUBMITTED = 'submitted';

    /** Signed by the checker or the approving engineer. */
    public const CHECKED = 'checked';

    /** Sent back with a reason, to be corrected and handed in again. */
    public const RETURNED = 'returned';

    protected $table = 'engineering_form_records';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'versions' => 'array',
            'record_no' => 'integer',
            'revision' => 'integer',
            'submitted_at' => 'datetime',
            'checked_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(ProjectEngineeringStage::class, 'project_engineering_stage_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function checkedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    /** @return array<string, mixed>|null the sheet this record answers */
    public function form(): ?array
    {
        return FieldFormCatalogue::find($this->form_code);
    }

    /** "E05-003": the sheet's Record ID. */
    public function reference(): string
    {
        return sprintf('%s-%03d', $this->form_code, $this->record_no);
    }

    /** Answers can change only before hand-in, or after being sent back. */
    public function isEditable(): bool
    {
        return in_array($this->status, [self::DRAFT, self::RETURNED], true);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::DRAFT => 'Draft',
            self::SUBMITTED => 'Waiting for check',
            self::CHECKED => 'Checked',
            self::RETURNED => 'Returned',
            default => str((string) $this->status)->headline()->toString(),
        };
    }
}

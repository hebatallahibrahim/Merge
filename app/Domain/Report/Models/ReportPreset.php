<?php

declare(strict_types=1);

namespace App\Domain\Report\Models;

use App\Enums\StaffPermission;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A saved report set-up. A ready report is offered under "Generate new"
 * and asks for the filters it names; a draft keeps one person's filters
 * and columns to come back to. As in the CRS, a ready report is either
 * for everyone (made by someone who manages reports) or for its maker.
 */
class ReportPreset extends Model
{
    public const READY = 'ready';

    public const DRAFT = 'draft';

    protected $fillable = [
        'kind', 'name', 'description', 'visible_filters', 'filters', 'columns', 'is_global', 'is_active', 'user_id',
    ];

    protected function casts(): array
    {
        return [
            'visible_filters' => 'array',
            'filters' => 'array',
            'columns' => 'array',
            'is_global' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $preset): void {
            $preset->user_id ??= auth()->id();
        });

        // Only someone who manages reports shares one with everyone, and a
        // draft is never shared.
        static::saving(function (self $preset): void {
            if ($preset->kind === self::DRAFT) {
                $preset->is_global = false;

                return;
            }

            $manages = auth()->user()?->hasStaffPermission(StaffPermission::ManageReports) ?? false;

            if ($preset->isDirty('is_global') && ! $manages) {
                $preset->is_global = (bool) $preset->getOriginal('is_global');
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** What this person may pick: shared ones and their own. */
    public function scopeUsableBy(Builder $query, ?User $user): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('is_global', true)->orWhere('user_id', $user?->getKey()));
    }

    /** What this person may change: their own, or any if they manage reports. */
    public function canBeChangedBy(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if ($this->kind !== self::DRAFT && $user->hasStaffPermission(StaffPermission::ManageReports)) {
            return true;
        }

        return (int) $this->user_id === (int) $user->getKey() && ! $this->is_global;
    }
}

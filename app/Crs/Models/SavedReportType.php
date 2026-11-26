<?php

namespace App\Crs\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavedReportType extends Model
{
    protected $fillable = [
        'name',
        'code',
        'description',
        'visible_filters',
        'default_columns',
        'is_active',
        'user_id',
        'is_global',
    ];

    protected $casts = [
        'visible_filters' => 'array',
        'default_columns' => 'array',
        'is_active' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeSelectableBy(Builder $query, $user): Builder
    {
        return $query->where(
            fn($q) =>
                $q->where('is_global', true)->orWhere('user_id', $user->id)
        );
    }

    public function scopeAccessibleBy(Builder $query, $user): Builder
    {
        if ($user->hasRole('super_admin')) {
            return $query;
        }

        return $query->where(
            fn($q) =>
                $q->where('is_global', true)->orWhere('user_id', $user->id)
        );
    }


    protected static function booted(): void
    {
        static::creating(function (SavedReportType $reportType) {
            if (auth()->check()) {
                $reportType->user_id = auth()->id();

                // If the user is not a super admin, force is_global to false
                if (!auth()->user()->hasRole('super_admin')) {
                    $reportType->is_global = false;
                }
            }
        });

        static::updating(function (SavedReportType $reportType) {
            if (auth()->check() && !auth()->user()->hasRole('super_admin')) {
                // Prevent non-super-admins from altering or spoofing the global status
                $reportType->is_global = $reportType->getOriginal('is_global');
            }
        });
    }
}

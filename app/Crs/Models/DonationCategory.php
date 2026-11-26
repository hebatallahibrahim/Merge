<?php

namespace App\Crs\Models;

use App\Crs\Models\Concerns\BelongsToTenant;
use App\Crs\Support\DonationCategoryTree;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class DonationCategory extends Model
{
    // use BelongsToTenant;
    use HasFactory;
    use LogsActivity;

    protected $fillable = ['name', 'main_category_id'];

    public function main_category(): BelongsTo
    {
        return $this->belongsTo(DonationCategory::class);
    }

    public function sub_category(): HasMany
    {
        return $this->children();
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'main_category_id');
    }

    protected static function booted(): void
    {
        static::saved(fn () => DonationCategoryTree::flush());
        static::deleted(fn () => DonationCategoryTree::flush());
    }

    public function scopeMain($query)
    {
        return $query->whereNull('main_category_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty();
    }

    // public function scopeForCurrentTenant($query)
    // {
    //     $user = auth()->user();

    //     if ($user->isSuperAdmin()) {
    //         return $query;
    //     }

    //     return $query->where(function ($q) use ($user) {
    //         $q->where('tenant_id', $user->tenant_id)
    //             ->orWhereNull('tenant_id');
    //     });
    // }
}

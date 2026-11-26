<?php

namespace App\Crs\Models;

use App\Crs\Models\Concerns\BelongsToTenant;
use App\Crs\Services\DashboardMetricsService;
use App\Crs\Support\CategoryTree;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Category extends Model
{
    // use BelongsToTenant;
    use HasFactory, LogsActivity;

    protected $fillable = ['name', 'code', 'main_category_id'];

    public function main_category(): BelongsTo
    {
        return $this->belongsTo(
            self::class,
            'main_category_id'
        );
    }

    public function sub_category(): HasMany
    {
        return $this->hasMany(
            self::class,
            'main_category_id'
        );
    }

    public function scopeMain($query)
    {
        return $query->whereNull('main_category_id');
    }

    public function projects()
    {
        return $this->hasMany(Project::class);
    }

    /**
     * True when any project (including soft-deleted ones) uses this category
     * as sector, sub-sector or child sector. Used to block deletion (BUG-007).
     */
    public function isInUse(): bool
    {
        return Project::withTrashed()
            ->where(fn($q) => $q->where('category_id', $this->id)
                ->orWhere('sub_category_id', $this->id)
                ->orWhere('child_category_id', $this->id))
            ->exists();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty();
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'main_category_id');
    }

    // merge with your existing booted() if you already have one
    protected static function booted(): void
    {
        $refresh = function (): void {
            CategoryTree::flush();
            app(DashboardMetricsService::class)->clearCache(); // dashboard sector lists
        };

        static::saved($refresh);
        static::deleted($refresh);
    }
}

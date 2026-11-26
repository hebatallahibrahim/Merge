<?php

namespace App\Crs\Models;

use App\Crs\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Goal extends Model
{
    // use BelongsToTenant;
    use HasFactory;
    use LogsActivity;

    protected $fillable = ['name', 'description'];

    public function projects()
    {
        return $this->belongsToMany(Project::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty();
    }
}

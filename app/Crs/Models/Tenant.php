<?php

namespace App\Crs\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Tenant extends Model
{
    // Single-tenant now (Baitulmaal only): the tenancy package is gone, the row stays.
    use LogsActivity;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'name',
        'logo',
        'plan',
        'is_active',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty();
    }
}

// public static function getCustomColumns(): array
// {
//     return [
//         'id',
//         'name',
//         'logo',
//         'plan',
//         'is_active',
//     ];
// }

// public function getDatabaseName(): string
// {
//     return 'u277399610_u277399610_ten';
// }

// public function createDatabase(): bool
// {
//     return true;
// }

// public function deleteDatabase(): bool
// {
//     return true;
// }

<?php

namespace App\Crs\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class NationalityProject extends Pivot
{
    protected $table = 'nationality_project';

    public static function mealsFromCalories(float $calories): int
    {
        return $calories > 0 ? (int) round($calories / 700) : 0;
    }

    protected static function booted(): void
    {
        static::saving(function (NationalityProject $pivot) {
            if (!empty($pivot->calories) && empty($pivot->meals)) {
                $pivot->meals = (int) round($pivot->calories / 700);
            }
        });
    }
}

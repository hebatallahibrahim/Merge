<?php

namespace App\Crs\Support;

final class ProgramImpactSectors
{
    public const FOOD = 'food';
    public const WATER = 'water';
    public const MEDICAL = ['medical', 'health'];
    public const SHELTER = 'shelter';
    public const MOSQUE = 'islamic given';

    public static function matches(?string $sector, string|array $keywords): bool
    {
        foreach ((array) $keywords as $keyword) {
            if (str_contains(strtolower($sector ?? ''), strtolower($keyword))) {
                return true;
            }
        }

        return false;
    }
}

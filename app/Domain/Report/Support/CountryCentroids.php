<?php

declare(strict_types=1);

namespace App\Domain\Report\Support;

/**
 * Where to put a country's bubble on the wells map: a point near the
 * middle of the country. Wells rarely carry their own coordinates (1 of
 * 711 on 3 December 2026), so the map works by country, as the CRS one
 * does. A country missing here is listed beside the map but not drawn.
 */
final class CountryCentroids
{
    private const POINTS = [
        'AF' => [33.9, 67.7], 'BD' => [23.7, 90.4], 'BF' => [12.2, -1.6], 'BJ' => [9.3, 2.3],
        'CI' => [7.5, -5.5], 'EG' => [26.8, 30.8], 'ET' => [9.1, 40.5], 'GH' => [7.9, -1.0],
        'GM' => [13.4, -15.3], 'GN' => [9.9, -9.7], 'GW' => [11.8, -15.2], 'ID' => [-2.5, 118.0],
        'IN' => [22.0, 79.0], 'IQ' => [33.2, 43.7], 'JO' => [30.6, 36.2], 'KE' => [0.0, 37.9],
        'LB' => [33.9, 35.9], 'LR' => [6.4, -9.4], 'MA' => [31.8, -7.1], 'ML' => [17.6, -4.0],
        'MM' => [21.9, 95.9], 'MR' => [21.0, -10.9], 'MW' => [-13.3, 34.3], 'MZ' => [-18.7, 35.5],
        'NE' => [17.6, 8.1], 'NG' => [9.1, 8.7], 'NP' => [28.4, 84.1], 'PK' => [30.4, 69.3],
        'PS' => [31.9, 35.2], 'SD' => [12.9, 30.2], 'SL' => [8.5, -11.8], 'SN' => [14.5, -14.5],
        'SO' => [5.2, 46.2], 'SS' => [6.9, 31.3], 'SY' => [34.8, 39.0], 'TD' => [15.5, 18.7],
        'TG' => [8.6, 0.8], 'TR' => [39.0, 35.2], 'TZ' => [-6.4, 34.9], 'UG' => [1.4, 32.3],
        'YE' => [15.6, 48.5], 'ZM' => [-13.1, 27.8],
    ];

    /** @return array{0: float, 1: float}|null */
    public static function of(string $iso): ?array
    {
        return self::POINTS[strtoupper($iso)] ?? null;
    }
}

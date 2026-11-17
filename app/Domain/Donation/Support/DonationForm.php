<?php

declare(strict_types=1);

namespace App\Domain\Donation\Support;

/**
 * What the two water forms on baitulmaal.org/donate offer, copied from
 * the forms themselves (10 November 2026) so a test donation asks the
 * same questions a donor is asked: the Water Sponsorship Form, where a
 * donor sponsors a named item, and Support a Cause, where the Water
 * Access fund takes a general gift of any amount.
 */
final class DonationForm
{
    public const WATER = 'water';

    public const CAUSE = 'cause';

    /** The fund on Support a Cause that is a general gift for water. */
    public const WATER_FUND = 'Water Access';

    /** Catalogue items that are not on the form, added by the team. */
    public const OTHER_GROUP = 'Other catalogue items';

    /** Sponsorship group => its items, in the form's order. */
    public const GROUPS = [
        'Sponsor a Water Project in Africa' => [
            'Water Truck Refill (Sudan)',
            'Water Truck Refill (Kenya)',
            'Water Truck Refill (Somalia)',
            'Electric Pump Well (Benin, Burkina Faso, Ghana, Liberia, Nigeria, or Togo)',
            'Electric Pump Well (Niger, Senegal, or The Gambia)',
            'Solar Well (Benin, Ghana, Liberia, Niger, Mali, Nigeria, Senegal, The Gambia, Togo)',
            'Artesian Well - Electric (Benin, Ghana, Nigeria, Togo)',
            'Artesian Well - Solar (Nigeria, Togo)',
            'Artesian Well - Solar (Benin, Ghana, or Mali)',
            'Artesian Well - Electric or Solar (Burkina Faso, Mozambique, or Niger))',
            'Artesian Well - Solar (Senegal or The Gambia)',
            'Borehole Well (Kenya)',
            'Borehole Well (Somalia)',
        ],
        'Sponsor a Water Project in Asia' => [
            'Hand Pump Well (Sindh - Pakistan)',
            'Hand Pump Well (KPK - Pakistan)',
            'Solar Well (Sindh - Pakistan)',
            'Hand Pump Well (Afghanistan)',
            'Solar Well (KPK - Pakistan)',
        ],
        'Sponsor a Water Project in the Middle East' => [
            'Water Truck Refill (Gaza - Palestine)',
            'Borehole Well (Yemen)',
        ],
        'Sponsor a Water Project in the U.S.' => [
            'One Month of Clean Water Distribution (Sand Branch, TX)',
        ],
    ];

    public const CURRENCIES = ['USD', 'GBP', 'EUR', 'CAD', 'AUD', 'NZD', 'AED', 'SAR', 'QAR', 'KWD', 'BHD', 'OMR', 'JOD', 'INR', 'PKR', 'BDT'];

    /** How often a Support a Cause gift repeats => the amounts offered, the middle one first chosen. */
    public const CAUSE_AMOUNTS = [
        'once' => ['amounts' => [1000, 500, 250, 100], 'default' => 250],
        'monthly' => ['amounts' => [100, 50, 25, 10], 'default' => 50],
        'yearly' => ['amounts' => [1000, 500, 250, 100], 'default' => 250],
    ];

    /** @return list<string> */
    public static function allItems(): array
    {
        return array_merge(...array_values(self::GROUPS));
    }

    public static function groupOf(?string $item): string
    {
        foreach (self::GROUPS as $group => $items) {
            if (in_array($item, $items, true)) {
                return $group;
            }
        }

        return self::OTHER_GROUP;
    }
}

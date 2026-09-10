<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\WellType;
use App\Domain\Sponsorship\Models\SponsorshipItem;
use Illuminate\Database\Seeder;

/**
 * The Water catalogue, transcribed from the live donation form with the
 * prices shown there.
 *
 * Names are copied exactly, because they are the matching key when a
 * gift arrives.
 */
class SponsorshipItemSeeder extends Seeder
{
    /** [form label, price, well type slug or null, creates a project, countries] */
    private const ITEMS = [
        ['Water Truck Refill (Sudan)', 175.00, 'water-truck-refill', false, ['SD']],
        ['Water Truck Refill (Kenya)', 234.83, 'water-truck-refill', false, ['KE']],
        ['Water Truck Refill (Somalia)', 235.00, 'water-truck-refill', false, ['SO']],

        ['Electric Pump Well (Benin, Burkina Faso, Ghana, Liberia, Nigeria, or Togo)',
            2996.50, 'electric-pump-well', true, ['BJ', 'BF', 'GH', 'LR', 'NG', 'TG']],
        ['Electric Pump Well (Niger, Senegal, or The Gambia)',
            4197.72, 'electric-pump-well', true, ['NE', 'SN', 'GM']],

        ['Solar Well (Benin, Ghana, Liberia, Niger, Mali, Nigeria, Senegal, The Gambia, Togo)',
            4559.42, 'solar-well', true, ['BJ', 'GH', 'LR', 'NE', 'ML', 'NG', 'SN', 'GM', 'TG']],

        ['Artesian Well - Electric (Benin, Ghana, Nigeria, Togo)',
            6497.48, 'artesian-electric', true, ['BJ', 'GH', 'NG', 'TG']],
        ['Artesian Well - Solar (Nigeria, Togo)',
            9117.07, 'artesian-solar', true, ['NG', 'TG']],
        ['Artesian Well - Solar (Benin, Ghana, or Mali)',
            11996.90, 'artesian-solar', true, ['BJ', 'GH', 'ML']],

        // Well type left null: the item names two possibilities and does
        // not decide between them. Operations resolves it per project.
        ['Artesian Well - Electric or Solar (Burkina Faso, Mozambique, or Niger))',
            15597.44, null, true, ['BF', 'MZ', 'NE']],

        ['Artesian Well - Solar (Senegal or The Gambia)',
            26391.97, 'artesian-solar', true, ['SN', 'GM']],

        ['Borehole Well (Kenya)', 79959.33, 'borehole-well', true, ['KE']],
        ['Borehole Well (Somalia)', 159918.07, 'borehole-well', true, ['SO']],
    ];

    public function run(): void
    {
        foreach (self::ITEMS as [$name, $price, $slug, $createsProject, $isoCodes]) {
            $item = SponsorshipItem::updateOrCreate(
                ['external_name' => $name],
                [
                    'donor_price' => $price,
                    'well_type_id' => $slug ? WellType::where('slug', $slug)->value('id') : null,
                    'creates_project' => $createsProject,
                    'currency' => 'USD',
                    'is_active' => true,
                ],
            );

            $item->countries()->sync(Country::whereIn('iso_code', $isoCodes)->pluck('id'));
        }
    }
}

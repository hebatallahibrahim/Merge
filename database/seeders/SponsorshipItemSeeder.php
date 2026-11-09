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
        ['Water Truck Refill (Kenya)', 235.00, 'water-truck-refill', false, ['KE']],
        ['Water Truck Refill (Somalia)', 235.00, 'water-truck-refill', false, ['SO']],

        ['Electric Pump Well (Benin, Burkina Faso, Ghana, Liberia, Nigeria, or Togo)',
            3000.00, 'electric-pump-well', true, ['BJ', 'BF', 'GH', 'LR', 'NG', 'TG']],
        ['Electric Pump Well (Niger, Senegal, or The Gambia)',
            4200.00, 'electric-pump-well', true, ['NE', 'SN', 'GM']],

        ['Solar Well (Benin, Ghana, Liberia, Niger, Mali, Nigeria, Senegal, The Gambia, Togo)',
            4560.00, 'solar-well', true, ['BJ', 'GH', 'LR', 'NE', 'ML', 'NG', 'SN', 'GM', 'TG']],

        ['Artesian Well - Electric (Benin, Ghana, Nigeria, Togo)',
            6500.00, 'artesian-electric', true, ['BJ', 'GH', 'NG', 'TG']],
        ['Artesian Well - Solar (Nigeria, Togo)',
            9120.00, 'artesian-solar', true, ['NG', 'TG']],
        ['Artesian Well - Solar (Benin, Ghana, or Mali)',
            12000.00, 'artesian-solar', true, ['BJ', 'GH', 'ML']],

        // Well type left null: the item names two possibilities and does
        // not decide between them. Operations resolves it per project.
        ['Artesian Well - Electric or Solar (Burkina Faso, Mozambique, or Niger))',
            15600.00, null, true, ['BF', 'MZ', 'NE']],

        ['Artesian Well - Solar (Senegal or The Gambia)',
            26400.00, 'artesian-solar', true, ['SN', 'GM']],

        ['Borehole Well (Kenya)', 80000.00, 'borehole-well', true, ['KE']],
        ['Borehole Well (Somalia)', 160000.00, 'borehole-well', true, ['SO']],

        ['Hand Pump Well (Sindh - Pakistan)', 290.00, 'shallow-hand-pump', true, ['PK']],
        ['Hand Pump Well (KPK - Pakistan)', 550.00, 'shallow-hand-pump', true, ['PK']],
        ['Solar Well (Sindh - Pakistan)', 850.00, 'solar-well', true, ['PK']],
        ['Hand Pump Well (Afghanistan)', 1800.00, 'shallow-hand-pump', true, ['AF']],
        ['Solar Well (KPK - Pakistan)', 2500.00, 'solar-well', true, ['PK']],

        ['Water Truck Refill (Gaza - Palestine)', 400.00, 'water-truck-refill', false, ['PS']],
        ['Borehole Well (Yemen)', 25000.00, 'borehole-well', true, ['YE']],

        // Water, but not a well, and in no country the programme builds in.
        ['One Month of Clean Water Distribution (Sand Branch, TX)', 50.00, null, false, []],

        // The general gift for water, from the Support a Cause form: any
        // amount, and no well of its own.
        ['Water Access', null, null, false, []],
    ];

    public function run(): void
    {
        // On the form, but not among the partner countries seeded so far.
        Country::firstOrCreate(['iso_code' => 'PS'], ['iso3' => 'PSE', 'name' => 'Palestine']);
        Country::firstOrCreate(['iso_code' => 'YE'], ['iso3' => 'YEM', 'name' => 'Yemen']);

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

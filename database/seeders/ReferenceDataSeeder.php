<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Implementer\Models\Implementer;
use App\Domain\Implementer\Models\ImplementerPrice;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Region;
use App\Domain\Project\Models\WellType;
use Illuminate\Database\Seeder;

/**
 * Partner data supplied by the client, plus the Pakistan MoU rates.
 *
 * Project types follow the client's three-group classification. West
 * African rates are not included because no agreements have been
 * supplied for them yet.
 */
class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        $countries = [
            ['AF', 'AFG', 'Afghanistan'],  ['BJ', 'BEN', 'Benin'],
            ['BF', 'BFA', 'Burkina Faso'], ['CI', 'CIV', 'Ivory Coast'],
            ['GM', 'GMB', 'The Gambia'],   ['GH', 'GHA', 'Ghana'],
            ['GW', 'GNB', 'Guinea-Bissau'], ['KE', 'KEN', 'Kenya'],
            ['LR', 'LBR', 'Liberia'],      ['ML', 'MLI', 'Mali'],
            ['MZ', 'MOZ', 'Mozambique'],   ['NE', 'NER', 'Niger'],
            ['NG', 'NGA', 'Nigeria'],      ['PK', 'PAK', 'Pakistan'],
            ['SN', 'SEN', 'Senegal'],      ['SO', 'SOM', 'Somalia'],
            ['SD', 'SDN', 'Sudan'],        ['TG', 'TGO', 'Togo'],
        ];

        foreach ($countries as [$iso2, $iso3, $name]) {
            Country::updateOrCreate(['iso_code' => $iso2], ['iso3' => $iso3, 'name' => $name]);
        }

        // The client's classification: wells, trucks, other.
        $types = [
            ['shallow-hand-pump', 'Shallow Well – Hand Pump', 'SH', 'wells'],
            ['shallow-electric', 'Shallow Well – Electric Pump', 'SE', 'wells'],
            ['shallow-solar', 'Shallow Well – Solar', 'SS', 'wells'],
            ['artesian-hand-pump', 'Artesian Well – Hand Pump', 'AH', 'wells'],
            ['artesian-solar', 'Artesian Well – Solar', 'AS', 'wells'],
            ['artesian-electric', 'Artesian Well – Electric', 'AE', 'wells'],
            ['deep-water-well', 'Deep Water Well', 'DW', 'wells'],
            ['borehole-well', 'Borehole Well', 'BH', 'wells'],
            ['solar-well', 'Solar Well', 'SW', 'wells'],
            ['electric-pump-well', 'Electric Pump Well', 'EP', 'wells'],
            ['water-truck-refill', 'Water Truck Refill', 'TR', 'trucks'],
            ['custom-well', 'Custom Well', 'CW', 'other'],
            ['water-tank', 'Water Tank', 'TK', 'other'],
            ['distribution-network', 'Distribution Network', 'DN', 'other'],
            ['sanitation', 'Sanitation / Sewage', 'SN', 'other'],
        ];

        foreach ($types as [$slug, $name, $code, $category]) {
            WellType::updateOrCreate(['slug' => $slug], [
                'name' => $name, 'code' => $code, 'category' => $category,
            ]);
        }

        // Provinces exist only where rates differ within a country.
        $pakistan = Country::where('iso_code', 'PK')->first();
        foreach (['Khyber Pakhtunkhwa', 'Sindh'] as $province) {
            Region::firstOrCreate(['country_id' => $pakistan->id, 'name' => $province]);
        }

        // Several partners operate across multiple countries.
        $partners = [
            'ALDIAA SOCIETY' => ['GH', 'BJ', 'BF', 'LR'],
            'ALATAA' => ['SN', 'GM', 'GW'],
            'Future Leaders Model Educational' => ['NG'],
            'ONG EL-DIAA CHARITY' => ['NE'],
            'ALOUAFA FIDELITE AU MAL' => ['ML'],
            'Association Aide et Developpement' => ['TG'],
            'African Association for Education and Development' => ['MZ'],
            'Ivorian Organization for Social Welfare and Development (OIBDS)' => ['CI'],
            'Help In Need' => ['PK'],
        ];

        foreach ($partners as $name => $isoCodes) {
            $implementer = Implementer::firstOrCreate(['name' => $name]);
            $implementer->countries()->syncWithoutDetaching(
                Country::whereIn('iso_code', $isoCodes)->pluck('id')
            );
            $implementer->ensureCode();
        }

        $this->seedPakistanRates($pakistan);
    }

    /** Rates from the signed MoU with Help In Need, 6 Jan – 31 Dec 2026. */
    private function seedPakistanRates(Country $pakistan): void
    {
        $implementer = Implementer::where('name', 'Help In Need')->first();

        if ($implementer === null) {
            return;
        }

        $rates = [
            ['Khyber Pakhtunkhwa', 'deep-water-well', 448.86],
            ['Khyber Pakhtunkhwa', 'solar-well', 2085.81],
            ['Sindh', 'deep-water-well', 285.65],
            ['Sindh', 'solar-well', 817.91],
        ];

        foreach ($rates as [$regionName, $slug, $price]) {
            ImplementerPrice::updateOrCreate([
                'implementer_id' => $implementer->id,
                'country_id' => $pakistan->id,
                'region_id' => Region::where('country_id', $pakistan->id)
                    ->where('name', $regionName)->value('id'),
                'well_type_id' => WellType::where('slug', $slug)->value('id'),
                'valid_from' => '2026-01-06',
                'valid_to' => '2026-12-31',
            ], [
                'price' => $price,
                'currency' => 'USD',
                'agreement_reference' => 'MoU HIN-PAK Water Access 2026',
            ]);
        }
    }
}

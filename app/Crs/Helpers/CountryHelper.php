<?php

namespace App\Crs\Helpers;

use App\Crs\Models\Project;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PragmaRX\Countries\Package\Countries;

class CountryHelper
{
    protected static ?Countries $instance = null;

    protected static array $customCountries = [
        'TS' => 'Turkey-Syria',
        'GL' => 'Global', // used by the Excel import for global programs (BUG-052)
    ];

    /** Region key (matches the Select options) => ISO country codes */
    /** Region key (matches the Select options) => ISO country codes */
    protected static array $regions = [
        'north_africa' => ['DZ', 'EG', 'LY', 'MA', 'SD', 'TN', 'EH'],
        'east_africa' => ['BI', 'KM', 'DJ', 'ER', 'ET', 'KE', 'MG', 'MW', 'MU', 'MZ', 'RW', 'SC', 'SO', 'SS', 'TZ', 'UG', 'ZM', 'ZW', 'YT', 'RE', 'SOL'],
        'central_africa' => ['AO', 'CM', 'CF', 'TD', 'CG', 'CD', 'GQ', 'GA', 'ST'],
        'south_africa' => ['BW', 'SZ', 'LS', 'NA', 'ZA'],
        'west_africa' => ['BJ', 'BF', 'CV', 'CI', 'GM', 'GH', 'GN', 'GW', 'LR', 'ML', 'MR', 'NE', 'NG', 'SN', 'SL', 'TG', 'SH'],

        'middle_east' => ['AE', 'BH', 'IR', 'IQ', 'IL', 'JO', 'KW', 'LB', 'OM', 'PS', 'QA', 'SA', 'SY', 'TR', 'YE', 'AM', 'AZ', 'GE', 'TS'],

        'south_asia' => ['AF', 'BD', 'BT', 'IN', 'LK', 'MV', 'NP', 'PK'],
        'central_asia' => ['KZ', 'KG', 'TJ', 'TM', 'UZ'],
        'east_asia' => ['CN', 'JP', 'KR', 'KP', 'MN', 'TW', 'HK', 'MO'],
        'southeast_asia' => ['BN', 'KH', 'ID', 'LA', 'MY', 'MM', 'PH', 'SG', 'TH', 'TL', 'VN'],

        'europe' => ['AL', 'AD', 'AT', 'BY', 'BE', 'BA', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IS', 'IE', 'IT', 'XK', 'LV', 'LI', 'LT', 'LU', 'MT', 'MD', 'MC', 'ME', 'NL', 'MK', 'NO', 'PL', 'PT', 'RO', 'RU', 'SM', 'RS', 'SK', 'SI', 'ES', 'SE', 'CH', 'UA', 'GB', 'VA', 'GI', 'GG', 'JE', 'IM', 'FO', 'AX', 'SJ'],

        'north_america' => [
            'US',
            'CA',
            'MX',
            'GT',
            'BZ',
            'SV',
            'HN',
            'NI',
            'CR',
            'PA',
            'CU',
            'DO',
            'HT',
            'JM',
            'BS',
            'BB',
            'TT',
            'BM',
            'AW',
            'AI',
            'AG',
            'BQ',
            'BL',
            'CW',
            'KY',
            'DM',
            'GD',
            'GP',
            'KN',
            'LC',
            'MF',
            'MQ',
            'MS',
            'PR',
            'PM',
            'SX',
            'TC',
            'VC',
            'VG',
            'VI'
        ],

        'south_america' => ['AR', 'BO', 'BR', 'CL', 'CO', 'EC', 'GY', 'PY', 'PE', 'SR', 'UY', 'VE', 'FK', 'GF'],

        'oceania' => ['AU', 'NZ', 'FJ', 'PG', 'SB', 'VU', 'WS', 'TO', 'KI', 'FM', 'MH', 'NR', 'PW', 'TV', 'NC', 'PF', 'GU', 'AS', 'CK', 'NU', 'TK', 'WF', 'NF', 'MP', 'PN', 'CC', 'CX'],
    ];

    /** Region key for a country code, or null when the country has no matching region. */
    public static function regionFor(?string $countryCode): ?string
    {
        if (blank($countryCode)) {
            return null;
        }

        $code = strtoupper($countryCode);

        foreach (static::$regions as $region => $codes) {
            if (in_array($code, $codes, true)) {
                return $region;
            }
        }

        return null;
    }

    protected static function countries(): Countries
    {
        return static::$instance ??= new Countries;
    }

    /** SQL expression for a trusted project table name or alias. */
    public static function programCountryCode(string $table = 'crs_projects'): string
    {
        return "CASE UPPER(TRIM({$table}.country))
            WHEN 'TURKIYE/N.SYRIA' THEN 'TS'
            ELSE NULLIF(UPPER(TRIM({$table}.country)), '')
        END";
    }

    /** @return array<string, array{0: float, 1: float}> */
    public static function programMapCentroids(): array
    {
        return once(function (): array {
            $path = resource_path('data/crs/country-centroids.json');
            $centroids = is_readable($path) ? (json_decode(file_get_contents($path), true) ?: []) : [];

            // The application uses GL for Global, which has no country pin.
            unset($centroids['GL']);

            return $centroids;
        });
    }

    /** @return array<string, string> Recorded location codes and labels. */
    public static function programCountryOptions(): array
    {
        return once(fn (): array => collect(static::recordedProgramCountryCodes())
            ->filter()
            ->mapWithKeys(fn (string $code): array => [$code => match ($code) {
                'TS' => 'Turkey–Syria',
                'GL' => 'Global',
                default => static::counterName($code) ?: $code,
            }])
            ->sort()
            ->all());
    }

    public static function hasUnpinnedPrograms(): bool
    {
        $centroids = static::programMapCentroids();

        foreach (static::recordedProgramCountryCodes() as $code) {
            if (! isset($centroids[$code ?? 'GL'])) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string|null> */
    private static function recordedProgramCountryCodes(): array
    {
        return once(fn (): array => Project::query()->notDraft()
            ->toBase()
            ->distinct()
            ->selectRaw(static::programCountryCode() . ' as country_code')
            ->pluck('country_code')
            ->all());
    }

    public static function country(): array
    {
        return once(fn() => Cache::rememberForever('global_countries_list_v2', function () {
            $countries = static::countries();

            return collect($countries->all())
                ->mapWithKeys(fn($c) => [
                    $c->cca2 => $c->name->common ?? null,
                ])
                ->filter(fn($name) => !blank($name))
                ->merge(static::$customCountries)
                ->toArray();
        }));
    }

    public static function counterName(?string $code): string
    {
        if (blank($code)) {
            return '-';
        }

        return static::country()[$code] ?? $code;
    }

    protected static function legacyStates(?string $countryCode): array
    {
        if (blank($countryCode) || array_key_exists(strtoupper($countryCode), static::$customCountries)) {
            return [];
        }

        $cacheKey = 'country_states:' . strtoupper($countryCode);

        return Cache::rememberForever($cacheKey, function () use ($countryCode) {
            try {
                $countries = static::countries();
                $country = $countries->where('cca2', strtoupper($countryCode))->first();

                if (!$country) {
                    return [];
                }

                $states = $country->hydrateStates()->states;

                $names = collect($states)
                    ->map(fn($s) => is_array($s) ? ($s['name'] ?? null) : ($s->name ?? null))
                    ->filter(fn($name) => !blank($name))
                    ->unique()
                    ->sort()
                    ->values();

                return $names->combine($names)->toArray();
            } catch (\Exception $e) {
                return [];
            }
        });
    }

    protected static function legacyCities(?string $countryCode): array
    {
        if (blank($countryCode) || array_key_exists(strtoupper($countryCode), static::$customCountries)) {
            return [];
        }

        $cacheKey = 'country_cities:' . strtoupper($countryCode);

        return Cache::rememberForever($cacheKey, function () use ($countryCode) {
            try {
                $countries = static::countries();
                $country = $countries->where('cca2', strtoupper($countryCode))->first();
                if (!$country) {
                    return [];
                }
                $country = $country->hydrate('cities');
                $cities = $country->cities ?? [];

                $names = collect($cities)
                    ->map(fn($c) => is_array($c)
                        ? ($c['name'] ?? $c['gn_ascii'] ?? null)
                        : ($c->name ?? $c->gn_ascii ?? null))
                    ->filter(fn($name) => !blank($name))
                    ->unique()
                    ->sort()
                    ->values();

                return $names->combine($names)->toArray();
            } catch (\Throwable) {
                return [];
            }
        });
    }

    public static function states(?string $countryCode): array
    {
        if (blank($countryCode) || array_key_exists(strtoupper($countryCode), static::$customCountries)) {
            return [];
        }

        $cc = strtoupper($countryCode);

        return Cache::rememberForever("geo_states:v1:{$cc}", function () use ($cc) {
            try {
                $names = DB::table('country_states')
                    ->where('country_code', $cc)
                    ->orderBy('name')
                    ->pluck('name');
            } catch (\Throwable) {
                return static::legacyStates($cc); // table not migrated yet
            }

            return $names->isEmpty()
                ? static::legacyStates($cc)
                : $names->combine($names)->all();
        });
    }

    public static function cities(?string $countryCode): array
    {
        if (blank($countryCode) || array_key_exists(strtoupper($countryCode), static::$customCountries)) {
            return [];
        }

        $cc = strtoupper($countryCode);

        return Cache::rememberForever("geo_cities:v1:{$cc}", function () use ($cc) {
            try {
                $names = DB::table('country_cities')
                    ->where('country_code', $cc)
                    ->distinct()
                    ->orderBy('name')
                    ->pluck('name');
            } catch (\Throwable) {
                return static::legacyCities($cc);
            }

            return $names->isEmpty()
                ? static::legacyCities($cc)
                : $names->combine($names)->all();
        });
    }

    public static function nationalities(): array
    {
        return once(function () {
            return Cache::rememberForever('global_nationalities_list_v2', function () {
                try {
                    $countries = static::countries();

                    return collect($countries->all())
                        ->mapWithKeys(function ($c) {
                            $nationality = $c->demonyms?->eng?->m ?? null;
                            $code = $c->cca2 ?? null;

                            return (is_string($nationality) && $nationality !== '' && $code)
                                ? [$code => $nationality]
                                : [];
                        })
                        ->sort()
                        ->put('GL', 'Global') // nationality for global programs (BUG-052)
                        ->toArray();
                } catch (\Exception $e) {
                    return [];
                }
            });
        });
    }

    public static function cityName(?string $countryCode): array
    {
        return array_values(self::cities($countryCode));
    }

    /**
     * Plain list of the package's city names for a country.
     * Used by CityMigrationMapper::mapForCountry(); it was called but never
     * defined, so `projects:migrate-city-to-city-new` crashed (BUG-032).
     *
     * @return array<int, string>
     */
    public static function cityNamesForCountry(?string $countryCode): array
    {
        return self::cityName($countryCode);
    }

    public static function clearCache(): void
    {
        Cache::forget('global_countries_list_v2');
        Cache::forget('global_nationalities_list_v2');
    }

    /** Forget every per-country states/cities cache (new DB-backed and old package-backed keys). */
    public static function flushGeoCache(): void
    {
        foreach (array_keys(static::country()) as $cc) {
            $cc = strtoupper((string) $cc);

            Cache::forget("geo_states:v1:{$cc}");
            Cache::forget("geo_cities:v1:{$cc}");
            Cache::forget("country_states:{$cc}");
            Cache::forget("country_cities:{$cc}");
        }
        Cache::forever('program_workbook_geo_revision', (string) \Illuminate\Support\Str::uuid());
    }
}

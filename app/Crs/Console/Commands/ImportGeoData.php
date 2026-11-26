<?php

namespace App\Crs\Console\Commands;

use App\Crs\Helpers\CountryHelper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportGeoData extends Command
{
    protected $signature = 'geo:import {states=states.csv} {cities=cities_slim.csv}';

    protected $description = 'Import states and cities from the dr5hn CSV files in storage/app';

    public function handle(): int
    {
        $statesPath = storage_path('app/' . $this->argument('states'));
        $citiesPath = storage_path('app/' . $this->argument('cities'));

        foreach ([$statesPath, $citiesPath] as $path) {
            if (!is_file($path)) {
                $this->error("File not found: {$path}");

                return self::FAILURE;
            }
        }

        // ---- states: top-level rows only (no parent_id) ----
        $states = [];      // "CC|name" => row
        $sourceKey = [];   // dr5hn id  => "CC|name"

        foreach ($this->rows($statesPath) as $r) {
            if (($r['parent_id'] ?? '') !== '' || blank($r['name'] ?? null) || blank($r['country_code'] ?? null)) {
                continue;
            }

            $cc = strtoupper($r['country_code']);
            $key = $cc . '|' . $r['name'];

            $states[$key] ??= [
                'source_id' => (int) $r['id'],
                'country_code' => $cc,
                'name' => $r['name'],
                'code' => ($r['iso2'] ?? '') !== '' ? mb_substr($r['iso2'], 0, 16) : null,
            ];
            $sourceKey[(int) $r['id']] = $key;
        }

        foreach (array_chunk(array_values($states), 500) as $chunk) {
            DB::table('country_states')->upsert($chunk, ['country_code', 'name'], ['source_id', 'code']);
        }
        $this->info('States imported: ' . count($states));

        // "CC|name" => our own id
        $dbIds = DB::table('country_states')->get(['id', 'country_code', 'name'])
            ->mapWithKeys(fn($s) => [$s->country_code . '|' . $s->name => $s->id]);

        // dr5hn id => our id
        $stateMap = [];
        foreach ($sourceKey as $sourceId => $key) {
            if (isset($dbIds[$key])) {
                $stateMap[$sourceId] = $dbIds[$key];
            }
        }

        // ---- cities: rebuilt from scratch each run ----
        DB::table('country_cities')->delete();

        $buffer = [];
        $total = 0;

        foreach ($this->rows($citiesPath) as $r) {
            if (blank($r['name'] ?? null) || blank($r['country_code'] ?? null)) {
                continue;
            }

            $buffer[] = [
                'country_code' => strtoupper($r['country_code']),
                'state_id' => $stateMap[(int) ($r['state_id'] ?? 0)] ?? null,
                'name' => $r['name'],
                'population' => (int) ($r['population'] ?? 0),
            ];

            if (count($buffer) >= 1000) {
                DB::table('country_cities')->insert($buffer);
                $total += count($buffer);
                $buffer = [];
            }
        }

        if ($buffer !== []) {
            DB::table('country_cities')->insert($buffer);
            $total += count($buffer);
        }
        $this->info('Cities imported: ' . $total);

        CountryHelper::flushGeoCache();
        $this->info('Cache cleared.');

        return self::SUCCESS;
    }

    /** @return \Generator<array<string, string>> */
    private function rows(string $path): \Generator
    {
        $h = fopen($path, 'rb');
        $header = fgetcsv($h);
        $header[0] = ltrim((string) $header[0], "\xEF\xBB\xBF"); // strip BOM

        while (($row = fgetcsv($h)) !== false) {
            if (count($row) === count($header)) {
                yield array_combine($header, $row);
            }
        }

        fclose($h);
    }
}
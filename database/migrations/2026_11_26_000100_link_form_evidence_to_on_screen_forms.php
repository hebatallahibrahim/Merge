<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Every evidence item of type "form" is now handed in by filling a form in
 * on screen (26 November 2026: "GPS location · Form" only offered an
 * upload). Only E02 was linked before. The names are written out here
 * rather than read from the catalogue, so this migration stays as it is
 * if the catalogue changes.
 */
return new class extends Migration
{
    private const LINKS = [
        'GPS location' => 'P01',
        'Beneficiaries' => 'P02',
        'Site assessment and beneficiaries' => 'P03',
        'Recommended drilling location and target depth' => 'E02',
        'Geological formations and water strikes' => 'E05',
        'Outstanding observations closed' => 'E15',
    ];

    public function up(): void
    {
        foreach (self::LINKS as $name => $code) {
            DB::table('stage_deliverable_definitions')
                ->where('type', 'form')
                ->where('name', $name)
                ->whereNull('form_code')
                ->update(['form_code' => $code]);
        }
    }

    public function down(): void
    {
        DB::table('stage_deliverable_definitions')
            ->whereIn('form_code', ['P01', 'P02', 'P03', 'E05', 'E15'])
            ->update(['form_code' => null]);
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Afghanistan arrives with the CRS well history (54 completed wells), so
 * databases seeded before it was added to ReferenceDataSeeder need it too.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('countries')->where('iso_code', 'AF')->exists()) {
            return;
        }

        DB::table('countries')->insert([
            'name' => 'Afghanistan',
            'iso_code' => 'AF',
            'iso3' => 'AFG',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $id = DB::table('countries')->where('iso_code', 'AF')->value('id');

        // Leave it in place once projects point at it.
        if ($id !== null && ! DB::table('projects')->where('country_id', $id)->exists()) {
            DB::table('countries')->where('id', $id)->delete();
        }
    }
};

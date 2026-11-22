<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The client wants two templates to pick from, a large well (all sixteen
 * stages) and a small one (four), with anything else chosen by hand.
 *
 * The other seeded templates (shallow wells) are switched off rather than
 * deleted, so a project already on one keeps its record. Their well types
 * go back to the type matrix those templates were copied from, so new
 * projects of those types start with the same stages as before.
 */
return new class extends Migration
{
    private const KEPT = ['Full well (all 16 stages)', 'Small well (4 stages)'];

    public function up(): void
    {
        $others = DB::table('engineering_templates')
            ->whereNotIn('name', self::KEPT)
            ->pluck('id');

        if ($others->isEmpty()) {
            return;
        }

        DB::table('well_types')
            ->whereIn('engineering_template_id', $others)
            ->update(['engineering_template_id' => null]);

        DB::table('engineering_templates')
            ->whereIn('id', $others)
            ->update(['is_active' => false, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Which types used which template is not kept, so the switch-off
        // is undone by hand if ever needed.
    }
};

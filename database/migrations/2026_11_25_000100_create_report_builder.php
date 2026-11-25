<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The report builder brought over from the Baitulmaal CRS (25 November
 * 2026): ready reports and drafts people save, the history of reports
 * run, and the permissions an Administrator ticks per staff member.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Extra grants on top of the role, e.g. reports.view.
            $table->json('staff_permissions')->nullable()->after('partner_permissions');
        });

        Schema::create('report_presets', function (Blueprint $table) {
            $table->id();
            // ready: a report others pick from "Generate new"; its filters
            // must be filled in. draft: one person's saved set-up.
            $table->string('kind')->default('ready');
            $table->string('name');
            $table->text('description')->nullable();
            $table->json('visible_filters')->nullable();
            $table->json('filters')->nullable();
            $table->json('columns')->nullable();
            $table->boolean('is_global')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['kind', 'is_active']);
        });

        Schema::create('report_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('report_preset_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->json('filters')->nullable();
            $table->json('columns')->nullable();
            $table->unsignedInteger('results_count')->default(0);
            $table->timestamps();
        });

        // Starting ready reports, like the CRS's annual and category
        // reports, so "Generate New" is not empty on day one.
        $now = now();

        foreach ([
            ['Annual report', 'Every well received in one year.', ['year']],
            ['Country report', 'Every well in one country.', ['country_id']],
            ['Partner report', 'Every well one partner is building or has built.', ['implementer_id']],
        ] as [$name, $description, $filters]) {
            DB::table('report_presets')->insert([
                'kind' => 'ready',
                'name' => $name,
                'description' => $description,
                'visible_filters' => json_encode($filters),
                'is_global' => true,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('report_runs');
        Schema::dropIfExists('report_presets');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('staff_permissions');
        });
    }
};

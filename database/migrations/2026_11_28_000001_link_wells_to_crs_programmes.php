<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Merge day 4: each well can point at the CRS programme it was funded under.
 *
 * The link is held on the well, because wells are edited only in the wells
 * module (client decision, 26 November 2026) and the CRS shows them read-only.
 * Existing wells are linked by code with `php artisan wells:link-crs`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->foreignId('crs_project_id')
                ->nullable()
                ->after('project_id')
                ->constrained('crs_projects', indexName: 'projects_crs_project_id_foreign')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropForeign('projects_crs_project_id_foreign');
            $table->dropColumn('crs_project_id');
        });
    }
};

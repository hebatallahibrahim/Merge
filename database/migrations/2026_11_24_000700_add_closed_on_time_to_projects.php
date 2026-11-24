<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Whether a well closed on or before its target date, decided at the
     * moment it closed (the client's On-Time Completion Rate KPI). Kept
     * then because the target is worked out from durations that may
     * later change; null where the well had no target, so it is left out
     * of the rate rather than counted either way.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->boolean('closed_on_time')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('closed_on_time');
        });
    }
};

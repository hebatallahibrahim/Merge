<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Where a project record came from.
     *
     * Historical projects predate the system and have no donation behind
     * them. Rather than inventing a gift to satisfy a foreign key, the
     * record says plainly how it got here.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            // gift · manual · imported
            $table->string('entry_source')->default('gift')->index()->after('project_id');

            // Only used by historical records, where the donor is known
            // but the gift was never in this system.
            $table->string('historical_donor_name')->nullable();
            $table->text('entry_note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn(['entry_source', 'historical_donor_name', 'entry_note']);
        });
    }
};

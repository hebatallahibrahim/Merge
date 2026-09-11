<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The prioritised queue used when a donation names no country.
     *
     * Priority is scored against agreed rules rather than kept as an
     * informal list, so the reason a country was chosen is auditable.
     */
    public function up(): void
    {
        Schema::create('waiting_list_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('country_id')->constrained();
            $table->foreignId('well_type_id')->nullable()->constrained();

            // Lower number sorts first.
            $table->unsignedSmallInteger('priority')->default(100);

            $table->unsignedTinyInteger('urgency')->nullable();
            $table->boolean('is_ready')->default(false);
            $table->boolean('has_approved_implementer')->default(false);

            $table->text('note')->nullable();
            $table->boolean('is_active')->default(true);

            $table->foreignId('set_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->index(['is_active', 'priority']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('waiting_list_entries');
    }
};

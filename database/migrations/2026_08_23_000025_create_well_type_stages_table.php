<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which stages a project type requires, and which are merely
     * available.
     *
     * A shallow well and an artesian well do not carry the same
     * evidence: the shallow one has no pumping test, the artesian one
     * adds chemical analysis. Held as data so the matrix can be adjusted
     * without a deployment.
     */
    public function up(): void
    {
        Schema::create('well_type_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('well_type_id')->constrained()->cascadeOnDelete();
            $table->string('stage');

            // required     — blocks the stage from being approved
            // optional     — may be done, does not hold anything up
            // not_applicable — never shown for this type
            $table->string('requirement')->default('required');

            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['well_type_id', 'stage']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('well_type_stages');
    }
};

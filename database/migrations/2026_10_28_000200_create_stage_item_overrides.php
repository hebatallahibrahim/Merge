<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One project's change to what a stage asks for: an item the template
 * requires made optional for this well, or the other way round. The
 * template itself is left as it is for every other project.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stage_item_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_engineering_stage_id')->constrained()->cascadeOnDelete();
            $table->foreignId('definition_id')->constrained('stage_deliverable_definitions')->cascadeOnDelete();
            $table->boolean('is_required');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['project_engineering_stage_id', 'definition_id'], 'stage_item_override_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stage_item_overrides');
    }
};

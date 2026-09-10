<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The engineering checklist, one row per stage per project.
     *
     * A fixed set of stages is created for every project rather than
     * assembled per project. Stages that do not apply are marked as such,
     * which keeps the reason visible instead of silently absent.
     */
    public function up(): void
    {
        Schema::create('project_engineering_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();

            // Matches EngineeringStage enum values.
            $table->string('stage');
            $table->unsignedTinyInteger('sequence');

            // pending · in_progress · submitted · approved · rejected · not_applicable
            $table->string('status')->default('pending')->index();

            // Held by the system until signed off.
            $table->boolean('is_approval_gate')->default(false);

            // Decided outside the system. Recorded, not judged.
            $table->boolean('is_recorded_outcome')->default(false);

            // required · optional · not_applicable — set from the well
            // type when the project is created, and editable after.
            $table->string('requirement')->default('required')->index();

            $table->date('started_at')->nullable();
            $table->date('completed_at')->nullable();

            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();

            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'stage']);
            $table->index(['project_id', 'sequence']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_engineering_stages');
    }
};

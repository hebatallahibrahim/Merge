<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Unified Program Lifecycle Structure (the client's requirement of
 * 1 December 2026): Main Phase → Common Sub-Phase → Program-Specific
 * Step, tracked per well with a full history.
 *
 * - project_lifecycle_steps: one row per step per well, with its status
 *   and when it started, completed and last changed.
 * - project_lifecycle_events: every status change and every move of the
 *   well's position, with when and who (null = the system).
 * - projects.lifecycle_*: the well's current position, kept on the
 *   project so the list can filter and sort by it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_lifecycle_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('step', 64);
            $table->string('sub_phase', 64);
            $table->string('phase', 40);
            $table->unsignedSmallInteger('sequence');
            $table->string('status', 20)->default('pending');
            $table->string('note', 255)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ticked_at')->nullable();
            $table->foreignId('ticked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('status_changed_at')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'step'], 'pls_project_step_unique');
            $table->index(['step', 'status'], 'pls_step_status_index');
        });

        Schema::create('project_lifecycle_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('step', 64)->nullable();
            $table->string('from_value', 64)->nullable();
            $table->string('to_value', 64);
            $table->string('note', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('occurred_at');

            $table->index(['project_id', 'occurred_at'], 'ple_project_time_index');
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->string('lifecycle_phase', 40)->nullable()->index();
            $table->string('lifecycle_sub_phase', 64)->nullable()->index();
            $table->string('lifecycle_step', 64)->nullable()->index();
            $table->string('lifecycle_step_status', 20)->nullable()->index();
            $table->timestamp('lifecycle_since')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropIndex(['lifecycle_phase']);
            $table->dropIndex(['lifecycle_sub_phase']);
            $table->dropIndex(['lifecycle_step']);
            $table->dropIndex(['lifecycle_step_status']);
            $table->dropColumn(['lifecycle_phase', 'lifecycle_sub_phase', 'lifecycle_step', 'lifecycle_step_status', 'lifecycle_since']);
        });

        Schema::dropIfExists('project_lifecycle_events');
        Schema::dropIfExists('project_lifecycle_steps');
    }
};

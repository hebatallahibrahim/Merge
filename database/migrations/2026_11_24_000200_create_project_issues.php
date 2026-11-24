<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One register for every issue and blocker on a well (the client's
     * workbook of 19 November 2026, "Centralize Issues & Blockers"). It
     * replaces the five "record hold / assign owner / verify resolution"
     * step sets the original workflow repeated in each phase.
     *
     * The columns follow the workbook's "Status & Issue Controls" sheet.
     */
    public function up(): void
    {
        Schema::create('project_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();

            // ISS-00001: unique across the system, as the workbook asks.
            $table->string('reference', 16)->unique();

            // The stage the well was at when the issue was raised.
            $table->string('phase');
            $table->string('category');
            $table->string('priority');
            $table->text('description');

            // A blocker puts the well On Hold: its stage cannot move until
            // the issue is resolved, or an exception lifts the hold.
            $table->boolean('blocks_progress')->default(false);
            $table->text('hold_exception')->nullable();
            $table->foreignId('hold_lifted_by')->nullable()->constrained('users');
            $table->timestamp('hold_lifted_at')->nullable();

            // open · in_progress · waiting · resolved · closed
            $table->string('status')->default('open')->index();

            $table->foreignId('opened_by')->nullable()->constrained('users');
            $table->foreignId('owner_id')->nullable()->constrained('users');
            $table->date('target_date')->nullable();
            $table->text('action_plan')->nullable();

            $table->unsignedTinyInteger('escalation_level')->default(0);
            $table->foreignId('escalated_to')->nullable()->constrained('users');
            $table->timestamp('escalated_at')->nullable();

            $table->text('resolution')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users');
            $table->timestamp('resolved_at')->nullable();

            $table->foreignId('verified_by')->nullable()->constrained('users');
            $table->timestamp('verified_at')->nullable();

            $table->timestamps();

            $table->index(['project_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_issues');
    }
};

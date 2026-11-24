<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Post-handover sustainability follow-up (the client's workbook of 19
     * November 2026, phase 07): scheduled visits after the well is handed
     * over, recording whether it still works, who maintains it, the
     * warranty, and any repair. They feed the Operational Wells Rate KPI.
     */
    public function up(): void
    {
        Schema::create('project_follow_ups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();

            $table->date('due_date');

            // operational · partly_operational · not_operational · no_response
            $table->string('operational_status')->nullable();
            $table->date('visited_on')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users');

            $table->string('maintenance_contact')->nullable();
            $table->date('warranty_until')->nullable();
            $table->text('findings')->nullable();
            $table->text('repair_action')->nullable();
            $table->text('report_link')->nullable();

            $table->timestamps();

            $table->index(['project_id', 'due_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_follow_ups');
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The reports owed on a well, with due dates and their status (the
     * client's workbook of 19 November 2026: progress, final project and
     * donor/impact reports, and the Reporting Compliance KPI, "reports
     * submitted on time / reports due").
     *
     * The table was made for stage reports and never used; it gains the
     * report's due date, status and who sent it, and a well may now have
     * several reports of one type (progress reports recur).
     */
    public function up(): void
    {
        // On MySQL the unique index also serves the foreign key on
        // project_id, so the key needs an index of its own before the
        // unique one can go (it failed on the live database, 24 November
        // 2026; SQLite never asked). Corrected in place, since this
        // migration had not completed on any MySQL database.
        Schema::table('project_reports', function (Blueprint $table) {
            $table->index('project_id', 'project_reports_project_id_index');
        });

        Schema::table('project_reports', function (Blueprint $table) {
            $table->dropUnique(['project_id', 'type']);
        });

        Schema::table('project_reports', function (Blueprint $table) {
            $table->date('due_date')->nullable()->index();
            // due · sent
            $table->string('status')->default('due');
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users');
            $table->text('sent_to')->nullable();
            $table->text('note')->nullable();
        });

        Schema::table('project_reports', function (Blueprint $table) {
            $table->date('reported_at')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('project_reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sent_by');
            $table->dropIndex(['due_date']);
            $table->dropColumn(['due_date', 'status', 'sent_at', 'sent_to', 'note']);
        });
    }
};

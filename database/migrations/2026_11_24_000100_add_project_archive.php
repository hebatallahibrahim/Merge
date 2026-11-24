<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Archiving a finished well (the client's workbook of 19 November
     * 2026, "Archive with controlled reopen"): the record is kept, routine
     * editing stops, and reopening needs authorisation and a reason.
     *
     * Archived is kept apart from the stage, as funding is. An archived
     * well is still a closed well for every count and report; it is the
     * record that is locked, not the stage that moved.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable()->index();
            $table->foreignId('archived_by')->nullable()->constrained('users');
        });

        // Every archive and every reopen, with who and why. The checklist
        // is kept as it stood, so an exception stays on the record.
        Schema::create('project_archive_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();

            // archived · reopened
            $table->string('action');
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->text('note')->nullable();
            $table->json('checklist')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_archive_events');

        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('archived_by');
            $table->dropIndex(['archived_at']);
            $table->dropColumn('archived_at');
        });
    }
};

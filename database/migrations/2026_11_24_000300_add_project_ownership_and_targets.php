<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Who owns a well, what happens next, and by when (the client's
     * workbook of 19 November 2026: "Named Project Owner and next action
     * owner for each active project", the master record's people fields,
     * and "Timeline & overdue escalation").
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            // The master record's location and people.
            $table->string('district')->nullable();
            $table->foreignId('project_owner_id')->nullable()->constrained('users');
            $table->foreignId('engineer_id')->nullable()->constrained('users');
            $table->string('contractor_name')->nullable();

            // The next thing to happen, who does it and by when. Its being
            // set is what makes a well "Pending Action".
            $table->string('next_action')->nullable();
            $table->foreignId('next_action_owner_id')->nullable()->constrained('users');
            $table->date('next_action_due')->nullable();

            // A target set by hand for the current stage, in place of the
            // one worked out from the stage durations below.
            $table->date('stage_target_date')->nullable();
        });

        // How long each stage should take, so a target date can be worked
        // out for every well. The workbook asks for timelines "by country
        // and well type": a row with both set wins over one with either,
        // which wins over the general row with neither.
        Schema::create('stage_durations', function (Blueprint $table) {
            $table->id();
            $table->string('stage');
            $table->foreignId('country_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('well_type_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('days');
            $table->timestamps();

            $table->unique(['stage', 'country_id', 'well_type_id'], 'stage_durations_scope_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stage_durations');

        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_owner_id');
            $table->dropConstrainedForeignId('engineer_id');
            $table->dropConstrainedForeignId('next_action_owner_id');
            $table->dropColumn(['district', 'contractor_name', 'next_action', 'next_action_due', 'stage_target_date']);
        });
    }
};

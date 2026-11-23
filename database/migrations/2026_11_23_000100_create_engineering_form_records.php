<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The client's engineering field forms (E01 to E18), filled in on
     * screen and saved (client decision, 23 November 2026).
     *
     * One row is one completed sheet: a shift, a sample, an inspection
     * lot. What the sheet asks is defined in FieldFormCatalogue, so the
     * answers are kept as JSON against the form's code rather than in a
     * table per form.
     */
    public function up(): void
    {
        Schema::create('engineering_form_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();

            // The stage the form is filled in at. Empty for E17 and E18,
            // which belong to no single stage. Named explicitly: the
            // generated name would pass MySQL's 64-character limit.
            $table->foreignId('project_engineering_stage_id')->nullable()
                ->constrained('project_engineering_stages', indexName: 'efr_stage_id_foreign')
                ->nullOnDelete();

            // E01 … E18, and the revision of the client's workbook the
            // record was filled in against.
            $table->string('form_code', 8);
            $table->string('form_revision', 8);

            // "Record ID / revision" on the sheet: numbered per project and
            // form, with the revision going up each time it is reopened.
            $table->unsignedInteger('record_no');
            $table->unsignedSmallInteger('revision')->default(1);

            // draft · submitted · checked · returned
            $table->string('status')->default('draft')->index();

            $table->json('data');

            // "Recorded by" on the sheet. The name is typed, since whoever
            // keys the form in is often not who stood on site.
            $table->string('recorded_by_name')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users');
            $table->timestamp('submitted_at')->nullable();

            // "Checked by" or "Approving engineer", and the verified date.
            $table->foreignId('checked_by')->nullable()->constrained('users');
            $table->timestamp('checked_at')->nullable();
            $table->text('check_note')->nullable();

            $table->timestamps();

            $table->unique(['project_id', 'form_code', 'record_no'], 'efr_project_form_record_unique');
        });

        // An evidence item can be answered by one of the forms: submitting
        // the form on screen then hands that item in.
        Schema::table('stage_deliverable_definitions', function (Blueprint $table) {
            $table->string('form_code', 8)->nullable();
        });

        // The one item already called a form under the sheet's own name.
        // Others are left for Engineering to link, since doing so changes
        // what counts as handed in.
        DB::table('stage_deliverable_definitions')
            ->where('type', 'form')
            ->where('name', 'Recommended drilling location and target depth')
            ->update(['form_code' => 'E02']);
    }

    public function down(): void
    {
        Schema::table('stage_deliverable_definitions', function (Blueprint $table) {
            $table->dropColumn('form_code');
        });

        Schema::dropIfExists('engineering_form_records');
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What the implementer must submit at each engineering stage.
     *
     * The definitions are configurable so the required documents,
     * photographs and test results can be set per stage without a
     * deployment. The exact list is still to be supplied by Engineering.
     */
    public function up(): void
    {
        Schema::create('stage_deliverable_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('stage')->index();
            $table->foreignId('well_type_id')->nullable()->constrained();

            $table->string('name');
            // document · photo · video · test_result · form
            $table->string('type');
            $table->unsignedSmallInteger('minimum_count')->default(1);
            $table->boolean('is_required')->default(true);

            // Set on anything we derived ourselves rather than received
            // from Engineering, so provisional entries stay visible and
            // do not quietly become permanent.
            $table->boolean('is_provisional')->default(false);

            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('stage_deliverable_submissions', function (Blueprint $table) {
            $table->id();
                        // Named explicitly: the generated name would exceed the
            // 64-character limit MySQL puts on identifiers.
            $table->foreignId('project_engineering_stage_id')
                ->constrained('project_engineering_stages', indexName: 'sds_stage_id_foreign')
                ->cascadeOnDelete();
            $table->foreignId('definition_id')->nullable()
                ->constrained('stage_deliverable_definitions')->nullOnDelete();

            $table->string('file_url')->nullable();
            $table->text('value')->nullable();
            $table->json('metadata')->nullable();

            $table->boolean('is_accepted')->default(false);
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();

            $table->foreignId('submitted_by')->nullable()->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stage_deliverable_submissions');
        Schema::dropIfExists('stage_deliverable_definitions');
    }
};

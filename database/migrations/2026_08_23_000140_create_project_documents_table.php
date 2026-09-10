<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Evidence attached to a project or one of its engineering stages.
     *
     * A document is either a link or an uploaded file, never both. Links
     * cover what already lives in Drive; uploads cover files that only
     * exist on someone's machine. Which one it is is recorded, so a
     * broken link is distinguishable from a missing upload.
     */
    public function up(): void
    {
        Schema::create('project_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();

            // Null for documents that belong to the project as a whole
            // rather than to one stage.
            $table->foreignId('engineering_stage_id')->nullable()
                ->constrained('project_engineering_stages')->nullOnDelete();

            $table->string('title');

            // report · photo · video · test_result · permit · contract · other
            $table->string('type')->default('report')->index();

            // link · upload
            $table->string('source')->default('link');
            $table->text('url')->nullable();
            $table->string('file_path')->nullable();

            $table->date('document_date')->nullable();
            $table->text('note')->nullable();

            $table->foreignId('added_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->index(['project_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_documents');
    }
};

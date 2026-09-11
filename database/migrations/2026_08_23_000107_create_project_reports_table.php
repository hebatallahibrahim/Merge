<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Evidence submitted at each execution stage.
     *
     * Three types are required: drilling, construction and inauguration.
     * Fields differ by type, so the type-specific ones live in a JSON
     * payload rather than as forty mostly-null columns.
     */
    public function up(): void
    {
        Schema::create('project_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();

            // drilling · construction · inauguration
            $table->string('type')->index();

            $table->date('reported_at');
            $table->string('location')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('depth', 8, 2)->nullable();

            // Drilling status, pump details, beneficiary counts, plaque
            // confirmation — whatever the type calls for.
            $table->json('details')->nullable();

            $table->string('media_url')->nullable();
            $table->boolean('media_received')->default(false);

            $table->boolean('is_approved')->default(false);
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();

            $table->foreignId('submitted_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->unique(['project_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_reports');
    }
};

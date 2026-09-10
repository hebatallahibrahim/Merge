<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A recorded deviation from the agreed specification.
     *
     * The contracted specification remains the reference. Where site
     * conditions, survey findings, drilling results or water testing
     * differ from what was expected, the change is documented here with
     * its technical justification and approval — rather than the design
     * being editable at will.
     */
    public function up(): void
    {
        Schema::create('technical_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('engineering_stage_id')->nullable()
                ->constrained('project_engineering_stages')->nullOnDelete();

            $table->text('original_specification');
            $table->text('revised_specification');

            // What was found on site that made the change necessary.
            $table->text('technical_justification');

            // pending · approved · rejected
            $table->string('status')->default('pending')->index();

            $table->foreignId('requested_by')->nullable()->constrained('users');
            $table->timestamp('requested_at')->nullable();

            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->text('decision_note')->nullable();

            // True where the change alters cost or scope materially.
            $table->boolean('is_major')->default(false);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('technical_changes');
    }
};

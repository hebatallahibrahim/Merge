<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();

            // Permanent and independent of the donation. Format:
            // GHA-WL-2026-0001 (country · type · year · sequence).
            // Never reissued, even if funding or implementer changes.
            $table->string('project_id')->unique();

            $table->foreignId('donation_id')->nullable()->constrained();
            $table->foreignId('well_type_id')->nullable()->constrained();
            $table->foreignId('implementer_id')->nullable()->constrained();

            // Operational stage only. Payment progress is deliberately
            // kept in payment_status so a financial milestone is never
            // mistaken for an operational one.
            $table->string('status')->index();
            $table->string('payment_status')->default('not_funded')->index();

            // --- country assignment, fully traceable ---
            $table->foreignId('country_id')->nullable()->constrained();
            $table->foreignId('region_id')->nullable()->constrained();
            // direct · assigned_by_manager · waiting_list
            $table->string('country_assignment_method')->nullable();
            $table->foreignId('country_assigned_by')->nullable()->constrained('users');
            $table->timestamp('country_assigned_at')->nullable();

            $table->foreignId('implementer_assigned_by')->nullable()->constrained('users');
            $table->timestamp('implementer_assigned_at')->nullable();

            $table->string('village')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();

            // Contract value, copied from the contract once signed.
            $table->decimal('contracted_amount', 14, 2)->nullable();
            $table->decimal('amount_received', 14, 2)->default(0);
            $table->char('currency', 3)->default('USD');

            $table->decimal('actual_depth', 8, 2)->nullable();
            $table->date('completed_at')->nullable();
            $table->date('closed_at')->nullable();

            $table->text('dedication')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->foreignId('reallocated_to_project_id')->nullable()
                ->constrained('projects')->nullOnDelete();

            $table->timestamps();

            $table->index(['status', 'country_id']);
            $table->index(['payment_status', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};

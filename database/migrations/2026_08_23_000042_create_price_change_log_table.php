<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every base-price change, with its reason and approval.
     *
     * Rates are set annually but may be adjusted mid-year for inflation.
     * Each adjustment is recorded rather than overwriting quietly, so the
     * pricing trail survives audit.
     */
    public function up(): void
    {
        Schema::create('price_change_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('implementer_price_id')->constrained()->cascadeOnDelete();

            $table->decimal('previous_price', 12, 2)->nullable();
            $table->decimal('new_price', 12, 2);
            $table->char('currency', 3)->default('USD');

            $table->date('effective_from');
            $table->text('reason');

            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();

            $table->foreignId('changed_by')->nullable()->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_change_log');
    }
};

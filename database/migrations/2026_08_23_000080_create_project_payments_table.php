<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Funds received against a project, and installments paid out.
     *
     * Payment status is kept apart from the project stage so that a
     * financial milestone is never mistaken for an operational one. A
     * project can be drilling and 70% funded at the same time.
     */
    public function up(): void
    {
        Schema::create('project_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();

            // funding_in  = money collected from donors toward this project
            // installment_out = money paid to the implementer
            $table->string('direction');

            $table->decimal('amount', 14, 2);
            $table->char('currency', 3)->default('USD');

            // 70 or 30 for outgoing installments; null for incoming.
            $table->unsignedTinyInteger('installment_percentage')->nullable();

            $table->foreignId('donation_id')->nullable()->constrained();

            $table->date('occurred_at');
            $table->text('note')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->index(['project_id', 'direction']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_payments');
    }
};

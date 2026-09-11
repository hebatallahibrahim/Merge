<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The agreement for one project.
     *
     * The contracted price is stored here as a copy, never as a lookup
     * into the rate table. Base prices change during the year; a project
     * already contracted must keep the figure it was agreed at.
     */
    public function up(): void
    {
        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('implementer_id')->constrained();

            // Copied at signing. Deliberately not a foreign key to the
            // current rate.
            $table->decimal('contracted_price', 14, 2);
            $table->char('currency', 3)->default('USD');
            $table->foreignId('source_price_id')->nullable()
                ->constrained('implementer_prices')->nullOnDelete();

            $table->text('specifications')->nullable();
            $table->date('expected_delivery')->nullable();
            $table->string('project_title')->nullable();
            $table->text('plaque_details')->nullable();

            $table->date('signed_at')->nullable();
            $table->foreignId('signed_by')->nullable()->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contracts');
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One agreed rate: implementer + country + well type, optionally
     * narrowed to a region, valid for the term of a signed MoU.
     *
     * Dates rather than a year, because agreements do not align to the
     * calendar — the Pakistan MoU runs 6 Jan to 31 Dec 2026 and is
     * subject to renewal at that date.
     */
    public function up(): void
    {
        Schema::create('implementer_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('implementer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('country_id')->constrained();
            $table->foreignId('well_type_id')->constrained();

            // Null means the rate applies across the whole country.
            $table->foreignId('region_id')->nullable()->constrained()->nullOnDelete();

            $table->decimal('price', 12, 2);
            $table->char('currency', 3)->default('USD');

            $table->date('valid_from');
            $table->date('valid_to');

            $table->string('agreement_reference')->nullable();
            $table->timestamps();

            $table->index(['implementer_id', 'country_id', 'well_type_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('implementer_prices');
    }
};

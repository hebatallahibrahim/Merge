<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * No country_id here on purpose. A single partner operates in several
     * countries — ALDIAA Society covers Ghana, Benin, Burkina Faso and
     * Liberia — so the relationship lives in the pivot table.
     */
    public function up(): void
    {
        Schema::create('implementers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('contact_name')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('implementers');
    }
};

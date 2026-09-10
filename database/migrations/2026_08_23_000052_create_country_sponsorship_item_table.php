<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Items cover groups of countries, so a gift narrows the destination
     * to a shortlist rather than naming one. Operations picks from it.
     */
    public function up(): void
    {
        Schema::create('country_sponsorship_item', function (Blueprint $table) {
            $table->id();
            $table->foreignId('country_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sponsorship_item_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['country_id', 'sponsorship_item_id'], 'country_item_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('country_sponsorship_item');
    }
};

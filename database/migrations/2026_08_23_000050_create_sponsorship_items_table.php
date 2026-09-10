<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The catalogue shown on the donation form.
     *
     * This is the bridge between an incoming gift and a well project.
     * Without it the webhook cannot tell a Solar Well from a Water Truck
     * Refill, and cannot know which well type was funded.
     */
    public function up(): void
    {
        Schema::create('sponsorship_items', function (Blueprint $table) {
            $table->id();

            // Exactly as it appears on the form. This is the matching key
            // when a gift arrives, so it must not be tidied up.
            $table->string('external_name');

            // The designation or product id, once the client confirms how
            // the item travels through to Virtuous.
            $table->string('external_reference')->nullable()->index();

            $table->foreignId('sponsorship_group_id')->nullable();

            // What the donor pays. Unrelated to what a partner is paid.
            $table->decimal('donor_price', 12, 2)->nullable();
            $table->char('currency', 3)->default('USD');

            // Whether a gift for this item opens a well project at all.
            $table->boolean('creates_project')->default(true);

            // Null where the item does not pin down one type, e.g.
            // "Artesian Well - Electric or Solar". Operations decides.
            $table->foreignId('well_type_id')->nullable()->constrained();

            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique('external_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sponsorship_items');
    }
};

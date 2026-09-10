<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A donation is not a project.
     *
     * One donation may fund several independent projects — a donor giving
     * for five wells produces one donation record and five projects. The
     * link is kept so funding can always be traced back.
     */
    public function up(): void
    {
        Schema::create('donations', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();

            // Virtuous owns the donor record; we only keep the keys.
            $table->unsignedBigInteger('virtuous_gift_id')->nullable()->unique();
            $table->unsignedBigInteger('virtuous_contact_id')->nullable()->index();
            $table->string('donor_name')->nullable();

            $table->foreignId('sponsorship_item_id')->nullable()->constrained();
            $table->unsignedInteger('quantity')->default(1);

            $table->decimal('amount', 14, 2);
            $table->char('currency', 3)->default('USD');

            // Recurring gifts accumulate against the projects they fund.
            $table->boolean('is_recurring')->default(false);

            // What the donor asked for, which may be a region or nothing
            // at all. The country actually used is held on the project.
            $table->foreignId('preferred_country_id')->nullable()->constrained('countries');
            $table->string('preferred_region_note')->nullable();

            $table->text('dedication')->nullable();
            $table->timestamp('received_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('donations');
    }
};

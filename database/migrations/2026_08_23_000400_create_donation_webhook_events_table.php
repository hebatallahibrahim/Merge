<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('donation_webhook_events')) {
            return;
        }

        Schema::create('donation_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider')->default('charitystack');
            $table->string('delivery_id')->nullable()->unique();
            $table->string('event_type')->nullable();
            $table->string('status')->default('pending')->index();
            $table->json('payload')->nullable();
            $table->json('headers')->nullable();
            $table->text('error')->nullable();
            $table->unsignedBigInteger('donation_id')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('donation_webhook_events');
    }
};

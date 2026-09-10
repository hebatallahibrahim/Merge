<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every webhook received, stored raw before anything is done with it.
     *
     * Two reasons. Virtuous retries failed deliveries up to five times
     * over twenty-four hours, so the same gift can arrive repeatedly and
     * must be recognised. And when a payload does not match what we
     * expected, the original is still here to look at.
     */
    public function up(): void
    {
        Schema::create('virtuous_webhook_events', function (Blueprint $table) {
            $table->id();

            // Virtuous event identifier. Unique, so a replayed delivery
            // is recognised and ignored rather than processed twice.
            $table->string('event_id')->nullable()->unique();
            $table->string('event_type')->index();
            $table->unsignedBigInteger('object_id')->nullable()->index();

            $table->json('payload');
            $table->string('signature')->nullable();
            $table->boolean('signature_valid')->default(false);

            // pending · processed · failed · ignored
            $table->string('processing_status')->default('pending')->index();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('processed_at')->nullable();
            $table->text('error')->nullable();

            $table->timestamp('received_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('virtuous_webhook_events');
    }
};

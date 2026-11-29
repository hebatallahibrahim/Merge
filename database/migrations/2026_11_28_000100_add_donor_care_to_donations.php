<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Donor Care (the client's workflow of 28 November 2026): how to reach
 * the donor, where their follow-up stands, and every email and note
 * about them, so the next person picks up where the last one stopped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            $table->string('donor_email')->nullable()->after('donor_name');
            $table->string('donor_phone', 50)->nullable()->after('donor_email');
            $table->string('donor_type', 30)->nullable()->after('donor_phone');
            $table->string('communication_status', 30)->nullable()->index();
        });

        Schema::create('donor_communications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('donation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            // email_sent, email_received, note or phone_call.
            $table->string('kind', 30);
            $table->string('template', 40)->nullable();
            // sent or draft; a note is always "sent".
            $table->string('status', 20)->default('sent');

            $table->string('to_email')->nullable();
            $table->string('subject')->nullable();
            $table->text('body')->nullable();
            // Names of what went with an email, and the files themselves.
            $table->json('attachments')->nullable();

            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index(['donation_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('donor_communications');

        Schema::table('donations', function (Blueprint $table) {
            $table->dropIndex(['communication_status']);
            $table->dropColumn(['donor_email', 'donor_phone', 'donor_type', 'communication_status']);
        });
    }
};

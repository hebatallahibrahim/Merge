<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Donor Care's workflow (client document, 28 November 2026): the donor's
 * contact details on the gift, where Donor Care stands with the donor,
 * and a log of every email and note.
 *
 * The donor's details come from the CRM later (integrations are phase
 * two), so until then Donor Care types them in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('donations', function (Blueprint $table): void {
            $table->string('donor_email')->nullable()->after('donor_name');
            $table->string('donor_phone')->nullable()->after('donor_email');
            $table->string('donor_type')->nullable()->after('donor_phone');
            $table->string('communication_status')->nullable()->after('donor_type')->index();
        });

        Schema::create('donor_communications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('donation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind');
            $table->string('template')->nullable();
            $table->string('recipient')->nullable();
            $table->string('subject')->nullable();
            $table->text('body');
            $table->json('attachments')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // An explicit default, so MariaDB does not reset it on every update.
            $table->timestamp('occurred_at')->useCurrent();
            $table->timestamps();

            $table->index(['donation_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('donor_communications');

        Schema::table('donations', function (Blueprint $table): void {
            $table->dropIndex(['communication_status']);
            $table->dropColumn(['donor_email', 'donor_phone', 'donor_type', 'communication_status']);
        });
    }
};

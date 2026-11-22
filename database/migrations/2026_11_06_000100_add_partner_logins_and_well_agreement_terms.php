<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The client's request of 6 November 2026.
 *
 * - A partner gets its own login, tied to the partner, and sees only the
 *   wells it is building.
 * - Each well's contract becomes a proper agreement: specifications,
 *   price and a start and end date, accepted by the partner online and
 *   printable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('implementer_id')->nullable()->after('role')
                ->constrained('implementers')->nullOnDelete();
        });

        Schema::table('contracts', function (Blueprint $table) {
            $table->date('starts_on')->nullable()->after('expected_delivery');
            $table->date('ends_on')->nullable()->after('starts_on');

            // The partner's acceptance, as given: who, the name they typed,
            // when and from where.
            $table->timestamp('accepted_at')->nullable()->after('signed_by');
            $table->foreignId('accepted_by')->nullable()->after('accepted_at')
                ->constrained('users')->nullOnDelete();
            $table->string('accepted_name')->nullable()->after('accepted_by');
            $table->string('accepted_ip', 45)->nullable()->after('accepted_name');
        });
    }

    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('accepted_by');
            $table->dropColumn(['starts_on', 'ends_on', 'accepted_at', 'accepted_name', 'accepted_ip']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('implementer_id');
        });
    }
};

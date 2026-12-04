<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The client's Finance review of 4 December 2026:
 *
 * - an adjustment to funds received is a Correction (a recording error)
 *   or a Refund (money returned to the donor), told apart on the row;
 * - the admin fee can be set as a rate of the gift as well as an amount;
 * - the final reconciliation moves through stages (in progress, pending
 *   approval, reconciled and closed) and is approved by a second person.
 *
 * Reconciliations already on record were signed off in one step, so they
 * stand as reconciled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_payments', function (Blueprint $table) {
            $table->string('adjustment_type', 20)->nullable()->after('expense_category');
        });

        // Corrections made so far were written with this note.
        DB::table('project_payments')
            ->where('direction', 'funding_in')
            ->where('note', 'like', 'Correction:%')
            ->update(['adjustment_type' => 'correction']);

        Schema::table('projects', function (Blueprint $table) {
            $table->decimal('admin_fee_rate', 5, 2)->nullable()->after('admin_fee');
        });

        Schema::table('financial_reconciliations', function (Blueprint $table) {
            $table->string('status', 30)->default('reconciled')->after('project_id');
            $table->timestamp('submitted_at')->nullable()->after('reconciled_at');
            $table->foreignId('approved_by')->nullable()->after('submitted_at')->constrained('users');
            $table->timestamp('approved_at')->nullable()->after('approved_by');
        });

        DB::table('financial_reconciliations')->update([
            'approved_by' => DB::raw('reconciled_by'),
            'approved_at' => DB::raw('reconciled_at'),
            'submitted_at' => DB::raw('reconciled_at'),
        ]);
    }

    public function down(): void
    {
        Schema::table('financial_reconciliations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['status', 'submitted_at', 'approved_at']);
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('admin_fee_rate');
        });

        Schema::table('project_payments', function (Blueprint $table) {
            $table->dropColumn('adjustment_type');
        });
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Funding controls and final reconciliation (the client's workbook of
     * 19 November 2026, "Funding confirmation control": donation amount,
     * approved budget, restrictions, allocated funds, funding gap,
     * commitments, expenses and surplus or shortfall; and "Final
     * reconciliation: required before closure or exception").
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            // What the well may cost, approved by Finance.
            $table->decimal('approved_budget', 14, 2)->nullable();
            $table->foreignId('budget_approved_by')->nullable()->constrained('users');
            $table->timestamp('budget_approved_at')->nullable();

            // The charity's share kept from the gift, and anything the
            // donor limited the money to.
            $table->decimal('admin_fee', 14, 2)->nullable();
            $table->text('donor_restriction')->nullable();
        });

        // Other costs besides the partner's instalments (transport, tests,
        // permits), recorded as a third kind of payment row.
        Schema::table('project_payments', function (Blueprint $table) {
            $table->string('expense_category')->nullable();
        });

        Schema::create('financial_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();

            // The figures as they stood, so a later payment does not
            // silently change what was signed off.
            $table->json('figures');

            // Why the money did not balance, where it did not.
            $table->text('explanation')->nullable();

            $table->foreignId('reconciled_by')->nullable()->constrained('users');
            $table->timestamp('reconciled_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_reconciliations');

        Schema::table('project_payments', function (Blueprint $table) {
            $table->dropColumn('expense_category');
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('budget_approved_by');
            $table->dropColumn(['approved_budget', 'budget_approved_at', 'admin_fee', 'donor_restriction']);
        });
    }
};

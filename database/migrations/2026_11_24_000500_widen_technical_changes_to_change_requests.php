<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Technical changes become change requests of every kind (the
     * client's workbook of 19 November 2026, "Project change control" and
     * its Change Request Template): site, project type, design, scope,
     * cost, schedule, partner or other, each with its cost, schedule,
     * donor-restriction and technical impact.
     *
     * The table is widened rather than replaced, so the design changes
     * already recorded stay where they are, as changes of type "design".
     */
    public function up(): void
    {
        Schema::table('technical_changes', function (Blueprint $table) {
            $table->string('reference', 16)->nullable()->unique();
            $table->string('change_type')->default('design');

            // Budget increase (positive) or decrease (negative), and where
            // the money comes from.
            $table->decimal('cost_impact', 14, 2)->nullable();
            $table->string('funding_source')->nullable();

            // Days added to (or taken from) the current stage's target.
            $table->integer('schedule_impact_days')->nullable();

            $table->text('donor_restriction_impact')->nullable();
            $table->text('compliance_impact')->nullable();
            $table->text('evidence')->nullable();

            // The record's values before an approved change applied, so the
            // baseline is never silently overwritten.
            $table->json('baseline')->nullable();
        });

        foreach (DB::table('technical_changes')->orderBy('id')->pluck('id') as $id) {
            DB::table('technical_changes')->where('id', $id)->update(['reference' => sprintf('CR-%05d', $id)]);
        }
    }

    public function down(): void
    {
        Schema::table('technical_changes', function (Blueprint $table) {
            $table->dropUnique(['reference']);
            $table->dropColumn([
                'reference', 'change_type', 'cost_impact', 'funding_source', 'schedule_impact_days',
                'donor_restriction_impact', 'compliance_impact', 'evidence', 'baseline',
            ]);
        });
    }
};

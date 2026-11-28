<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * On the live MariaDB, a required timestamp column that is the first in
 * its table was created as "DEFAULT current_timestamp() ON UPDATE
 * current_timestamp()" (the server's old timestamp defaults). Any change
 * to the row that did not set the column itself then overwrote it with
 * the time of the change: found on 28 November 2026 when recording a
 * donor email moved the gift's received date to that day. A partner's
 * location link could lose its expiry date the same way.
 *
 * Each keeps its value now; the default for new rows stays. SQLite never
 * had the problem.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'donations' => 'received_at',
        'financial_reconciliations' => 'reconciled_at',
        'location_requests' => 'expires_at',
        'project_field_changes' => 'changed_at',
        'project_status_histories' => 'changed_at',
    ];

    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach (self::COLUMNS as $table => $column) {
            DB::statement("ALTER TABLE `{$table}` MODIFY `{$column}` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");
        }
    }

    public function down(): void
    {
        // Putting the reset back would only bring the fault back.
    }
};

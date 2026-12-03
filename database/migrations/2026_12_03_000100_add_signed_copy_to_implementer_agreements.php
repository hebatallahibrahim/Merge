<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The signed copy of a partner's annual agreement (client, 3 December 2026:
 * an annual agreement beside the one per project). Kept on the private disk.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('implementer_agreements', function (Blueprint $table) {
            $table->string('signed_file_path')->nullable()->after('valid_to');
        });
    }

    public function down(): void
    {
        Schema::table('implementer_agreements', function (Blueprint $table) {
            $table->dropColumn('signed_file_path');
        });
    }
};

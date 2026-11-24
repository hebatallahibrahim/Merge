<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A field form reopened as its next revision keeps the version that
     * was handed in and signed, with who signed it and when, so a
     * correction never erases what was signed (found in the review of 24
     * November 2026).
     */
    public function up(): void
    {
        Schema::table('engineering_form_records', function (Blueprint $table) {
            $table->json('versions')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('engineering_form_records', function (Blueprint $table) {
            $table->dropColumn('versions');
        });
    }
};

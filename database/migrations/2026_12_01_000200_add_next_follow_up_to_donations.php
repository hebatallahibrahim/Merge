<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The date Donor Care means to contact the donor again, and what about
 * (the client's Donor Care design, Screen 02, "Next Follow-up").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            $table->date('next_follow_up_on')->nullable()->index();
            $table->string('next_follow_up_note', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            $table->dropIndex(['next_follow_up_on']);
            $table->dropColumn(['next_follow_up_on', 'next_follow_up_note']);
        });
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One users table for both systems (merge day 3). CRS accounts are merged
 * in by email by crs:import-dump. A CRS-only account has no wells role, so
 * the role is now nullable with no default: an empty role means no wells
 * access, where it used to mean Viewer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('avatar_path')->nullable();
            $table->string('role')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('avatar_path');
            $table->string('role')->nullable(false)->default('viewer')->change();
        });
    }
};

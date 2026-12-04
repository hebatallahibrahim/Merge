<?php

declare(strict_types=1);

use App\Crs\Models\ProgramComment;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The CRS migrations between 6cff2d1 and 778b3df, applied to this app's
 * CRS tables (its `projects` is `crs_projects` here):
 * - 2026_11_28_000001: the "delete a discussion thread" permission, for admins;
 * - 2026_11_30_000001: a programme's sub-phase, and Hold / Blocked becoming
 *   Post-handover follow-up / Sustainability follow-up.
 *
 * A CRS backup taken after those migrations already carries both, so each
 * step checks first: crs:import-dump can load such a backup over this.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('crs_projects', 'sub_phase')) {
            Schema::table('crs_projects', function (Blueprint $table): void {
                $table->string('sub_phase', 64)->nullable();
            });
        }

        DB::table('crs_projects')->where('status', 'hold_blocked')->update([
            'status' => 'post_handover_follow_up',
            'sub_phase' => 'sustainability_follow_up',
        ]);

        $permission = Permission::findOrCreate(ProgramComment::DELETE_THREAD_PERMISSION, 'web');

        Role::query()->where('guard_name', 'web')->whereIn('name', ['admin', 'super_admin'])->get()
            ->each(fn (Role $role) => $role->givePermissionTo($permission));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('crs_projects')->where('status', 'post_handover_follow_up')->update(['status' => 'hold_blocked']);

        if (Schema::hasColumn('crs_projects', 'sub_phase')) {
            Schema::table('crs_projects', function (Blueprint $table): void {
                $table->dropColumn('sub_phase');
            });
        }

        Permission::query()
            ->where('name', ProgramComment::DELETE_THREAD_PERMISSION)
            ->where('guard_name', 'web')
            ->first()?->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

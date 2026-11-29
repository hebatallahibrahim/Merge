<?php

declare(strict_types=1);

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Who signs each gate, decides each change request and reopens an
 * archived well became ticks on the Staff screen (29 November 2026).
 * Everyone already on the system is ticked for what their role let them
 * do, so nothing changes until an Administrator changes it. Report ticks
 * already given are kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->orderBy('id')->select(['id', 'role', 'staff_permissions'])->each(function (object $user): void {
            $role = UserRole::tryFrom((string) $user->role);

            if ($role === null || $role === UserRole::Administrator || $role->isPartner()) {
                return;
            }

            $current = json_decode((string) ($user->staff_permissions ?? '[]'), true) ?: [];
            $ticked = array_values(array_unique([...$current, ...StaffPermission::defaultsFor($role)]));

            DB::table('users')->where('id', $user->id)->update(['staff_permissions' => json_encode($ticked)]);
        });
    }

    public function down(): void
    {
        // Only the report ticks existed before.
        DB::table('users')->orderBy('id')->select(['id', 'staff_permissions'])->each(function (object $user): void {
            $current = json_decode((string) ($user->staff_permissions ?? '[]'), true) ?: [];
            $reports = array_values(array_filter($current, fn (string $p): bool => str_starts_with($p, 'reports.')));

            DB::table('users')->where('id', $user->id)->update(['staff_permissions' => json_encode($reports)]);
        });
    }
};

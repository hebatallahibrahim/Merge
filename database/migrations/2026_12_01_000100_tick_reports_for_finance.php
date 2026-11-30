<?php

declare(strict_types=1);

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Finance now starts out ticked for reports (the client's Finance
 * workflow, step 8). Finance users already on the system get the tick too,
 * so they can open Reports without an Administrator doing it by hand.
 * Their other ticks are kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->where('role', UserRole::Finance->value)->orderBy('id')
            ->select(['id', 'staff_permissions'])
            ->each(function (object $user): void {
                $current = json_decode((string) ($user->staff_permissions ?? '[]'), true) ?: [];
                $ticked = array_values(array_unique([...$current, StaffPermission::ViewReports->value]));

                DB::table('users')->where('id', $user->id)->update(['staff_permissions' => json_encode($ticked)]);
            });
    }

    public function down(): void
    {
        // Left as is: some of these Finance users may have been ticked for
        // reports by hand before, and taking the tick away would undo that.
    }
};

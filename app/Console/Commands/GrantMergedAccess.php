<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Platform\GrantMergedAccess as Grant;
use Illuminate\Console\Command;

/**
 * Run once at go-live, after crs:import-dump (see docs/merge-go-live.md).
 */
class GrantMergedAccess extends Command
{
    protected $signature = 'merge:grant-access';

    protected $description = 'Give CRS users their Water Wells role, wells admins CRS super_admin, and super_admin View:UserManagement';

    public function handle(Grant $grant): int
    {
        $result = $grant->handle();

        $this->info("{$result['wells']} CRS users can now open Water Wells");
        $this->info("{$result['crs']} wells Administrators are now CRS super_admin");
        $this->info($result['permission'] ? 'super_admin given View:UserManagement' : 'super_admin already had View:UserManagement');

        return self::SUCCESS;
    }
}

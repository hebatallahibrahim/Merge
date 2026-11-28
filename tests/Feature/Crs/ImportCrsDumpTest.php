<?php

declare(strict_types=1);

namespace Tests\Feature\Crs;

use App\Console\Commands\ImportCrsDump;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ImportCrsDumpTest extends TestCase
{
    use RefreshDatabase;

    private string $dump;

    protected function setUp(): void
    {
        parent::setUp();

        // Same shape as the CRS "Backup" page output.
        $sql = <<<'SQL'
SET FOREIGN_KEY_CHECKS=0;

DROP TABLE IF EXISTS `tenants`;
CREATE TABLE `tenants` (
  `id` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `tenants` VALUES
('baitulmaal','Baitulmaal');

DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` varchar(255) DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `password` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `avatar_path` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `users` VALUES
('1','baitulmaal','Admin','admin@crs.test','$2y$12$hash',NULL,NULL,NULL),
('2','baitulmaal','O\'Brien, Sara','sara@crs.test','$2y$12$hash','2026-08-12 06:58:05','2026-08-12 06:58:05','user-avatars/2/fd6c439e-5988-4c1f-a5a0-e4c6c428559b.webp');

DROP TABLE IF EXISTS `projects`;
CREATE TABLE `projects` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `sub_code` varchar(100) NOT NULL,
  `title` text NOT NULL,
  `donate_type` enum('Cash','In_kind') NOT NULL,
  `notes` text DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `projects` VALUES
('1','S-1','Wells (phase 2), \"Gaza\"','Cash','line one\nline two \\ done');

DROP TABLE IF EXISTS `roles`;
CREATE TABLE `roles` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `guard_name` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `roles` VALUES
('2','super_admin','web',NULL,NULL);

DROP TABLE IF EXISTS `activity_log`;
CREATE TABLE `activity_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `description` text NOT NULL,
  `causer_type` varchar(255) DEFAULT NULL,
  `causer_id` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `activity_log` VALUES
('1','logged in','App\\Models\\User','2'),
('2','logged in','App\\Models\\User','99');

DROP TABLE IF EXISTS `model_has_roles`;
CREATE TABLE `model_has_roles` (
  `role_id` bigint(20) unsigned NOT NULL,
  `model_type` varchar(255) NOT NULL,
  `model_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`role_id`,`model_id`,`model_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `model_has_roles` VALUES
('2','App\\Models\\User','1');

DROP TABLE IF EXISTS `notifications`;
CREATE TABLE `notifications` (
  `id` char(36) NOT NULL,
  `type` varchar(255) NOT NULL,
  `notifiable_type` varchar(255) NOT NULL,
  `notifiable_id` bigint(20) unsigned NOT NULL,
  `data` text NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `notifications` VALUES
('18aad366-a2d6-4500-97e3-9fec60c1a76c','Filament\\Notifications\\DatabaseNotification','App\\Models\\User','2','{"title":"Sara mentioned you"}');

SET FOREIGN_KEY_CHECKS=1;
SQL;

        $this->dump = tempnam(sys_get_temp_dir(), 'crs').'.sql';
        file_put_contents($this->dump, $sql);
    }

    protected function tearDown(): void
    {
        @unlink($this->dump);

        parent::tearDown();
    }

    public function test_it_loads_the_crs_tables_under_their_merged_names(): void
    {
        $this->artisan('crs:import-dump', ['path' => $this->dump])->assertSuccessful();

        // Programmes are renamed; the wells projects table is left alone.
        $this->assertSame(1, DB::table('crs_projects')->count());
        $this->assertSame(0, DB::table('projects')->count());

        // CRS accounts join the shared users table, with no wells role.
        $this->assertSame(2, User::query()->count());
        $sara = User::query()->where('email', 'sara@crs.test')->firstOrFail();
        $this->assertNull($sara->role);
        // The hash is kept as it is, not hashed again.
        $this->assertSame('$2y$12$hash', DB::table('users')->where('id', $sara->id)->value('password'));

        // MySQL escapes come through as the original text.
        $this->assertSame("O'Brien, Sara", $sara->name);
        $project = DB::table('crs_projects')->first();
        $this->assertSame('Wells (phase 2), "Gaza"', $project->title);
        $this->assertSame("line one\nline two \\ done", $project->notes);

        // CRS class names point at the ported models; the user class is the shared one.
        $this->assertSame(User::class, DB::table('model_has_roles')->value('model_type'));
        $this->assertTrue(User::query()->where('email', 'admin@crs.test')->firstOrFail()->hasRole('super_admin'));
    }

    public function test_a_crs_account_with_a_wells_email_joins_that_account(): void
    {
        // Created first, so the CRS ids (1, 2) and the merged ids differ.
        $wells = User::factory()->create(['email' => 'SARA@crs.test', 'name' => 'Sara Wells', 'role' => UserRole::Finance]);

        $this->artisan('crs:import-dump', ['path' => $this->dump])->assertSuccessful();

        $this->assertSame(2, User::query()->count());

        // The wells sign-in and role stay as they were.
        $wells->refresh();
        $this->assertSame('Sara Wells', $wells->name);
        $this->assertSame(UserRole::Finance, $wells->role);

        // CRS user 1 (the admin) is now another id: its role moved with it.
        $admin = User::query()->where('email', 'admin@crs.test')->firstOrFail();
        $this->assertNotSame(1, $admin->id);
        $this->assertTrue($admin->hasRole('super_admin'));
        $this->assertFalse($wells->hasRole('super_admin'));

        // CRS user 2 (Sara) is the wells account; a user the CRS no longer has is cleared.
        // (Activity rows get new ids: the wells side already logged creating Sara.)
        $causers = DB::table('activity_log')->where('description', 'logged in')->orderBy('id')->pluck('causer_id')->all();
        $this->assertSame([(string) $wells->id, null], $causers);
    }

    public function test_fresh_replaces_the_crs_rows_instead_of_doubling_them(): void
    {
        $this->artisan('crs:import-dump', ['path' => $this->dump])->assertSuccessful();
        $this->artisan('crs:import-dump', ['path' => $this->dump, '--fresh' => true])->assertSuccessful();

        $this->assertSame(2, User::query()->count());
        $this->assertSame(1, DB::table('model_has_roles')->count());
        // The CRS's own rows, not doubled. (Giving the admin a wells role at
        // the end is logged as an account change, which is the app's own.)
        $this->assertSame(2, DB::table('activity_log')->where('batch_uuid', ImportCrsDump::IMPORT_BATCH)->count());
    }

    public function test_running_fresh_again_keeps_what_the_wells_side_wrote(): void
    {
        // What the merged app writes to the shared tables between two runs.
        $wellsNotification = (string) Str::uuid();
        DB::table('notifications')->insert([
            'id' => $wellsNotification,
            'type' => 'Filament\\Notifications\\DatabaseNotification',
            'notifiable_type' => User::class,
            'notifiable_id' => User::factory()->create()->id,
            'data' => '{"title":"Stage advanced"}',
        ]);
        DB::table('activity_log')->insert(['description' => 'wells account changed']);

        $this->artisan('crs:import-dump', ['path' => $this->dump])->assertSuccessful();
        // A second full run, as on a retried go-live, must not trip over the
        // CRS notification it loaded the first time.
        $this->artisan('crs:import-dump', ['path' => $this->dump, '--fresh' => true])->assertSuccessful();

        $this->assertSame(2, DB::table('notifications')->count());
        $this->assertTrue(DB::table('notifications')->where('id', $wellsNotification)->exists());
        $this->assertSame(1, DB::table('activity_log')->where('description', 'wells account changed')->count());
        $this->assertSame(2, DB::table('activity_log')->where('batch_uuid', ImportCrsDump::IMPORT_BATCH)->count());
    }

    public function test_uploads_come_across_and_avatars_follow_the_merged_id(): void
    {
        Storage::fake('local');
        // A wells account first, so the CRS users get ids other than 1 and 2.
        User::factory()->create(['email' => 'wells@wms.test']);

        $crs = sys_get_temp_dir().'/crs-storage-'.Str::random(8);
        File::ensureDirectoryExists("{$crs}/private/user-avatars/2");
        File::put("{$crs}/private/user-avatars/2/fd6c439e-5988-4c1f-a5a0-e4c6c428559b.webp", 'thumb');
        File::put("{$crs}/private/user-avatars/2/fd6c439e-5988-4c1f-a5a0-e4c6c428559b.webp.preview.webp", 'preview');
        File::ensureDirectoryExists("{$crs}/private/user-avatars/77");
        File::ensureDirectoryExists("{$crs}/private/program-discussions/1");
        File::put("{$crs}/private/program-discussions/1/report.pdf", 'pdf');
        File::ensureDirectoryExists("{$crs}/templates");
        File::put("{$crs}/templates/test_import_template.xlsx", 'xlsx');

        try {
            $this->artisan('crs:import-dump', ['path' => $this->dump, '--files' => $crs])
                ->expectsOutputToContain('1 attachments, 1 avatars, 1 templates')
                ->expectsOutputToContain('avatars left out, their CRS user is not in this backup: 77')
                ->assertSuccessful();

            $sara = User::query()->where('email', 'sara@crs.test')->firstOrFail();
            $this->assertNotSame(2, $sara->id);
            $this->assertSame("user-avatars/{$sara->id}/fd6c439e-5988-4c1f-a5a0-e4c6c428559b.webp", $sara->avatar_path);
            Storage::disk('local')->assertExists($sara->avatar_path);
            Storage::disk('local')->assertExists($sara->avatar_path.'.preview.webp');
            // The CRS shows it again under the new id.
            $this->assertNotNull($sara->getFilamentAvatarUrl());

            Storage::disk('local')->assertExists('program-discussions/1/report.pdf');
            $this->assertFileExists(storage_path('app/templates/test_import_template.xlsx'));
        } finally {
            File::deleteDirectory($crs);
            File::delete(storage_path('app/templates/test_import_template.xlsx'));
        }
    }

    public function test_a_retried_import_keeps_the_go_live_access(): void
    {
        $wellsAdmin = User::factory()->create(['role' => UserRole::Administrator]);

        $this->artisan('crs:import-dump', ['path' => $this->dump])->assertSuccessful();
        $this->artisan('crs:import-dump', ['path' => $this->dump, '--fresh' => true])->assertSuccessful();

        // Reloading the CRS roles must not undo the access decisions.
        $this->assertTrue($wellsAdmin->fresh()->hasRole('super_admin'));
        $this->assertTrue(User::query()->where('email', 'admin@crs.test')->firstOrFail()->can('View:UserManagement'));
        $this->assertSame(UserRole::Administrator, User::query()->where('email', 'admin@crs.test')->firstOrFail()->role);
    }

    public function test_a_wrong_files_folder_stops_before_anything_is_loaded(): void
    {
        $this->artisan('crs:import-dump', ['path' => $this->dump, '--files' => sys_get_temp_dir().'/no-such-crs'])
            ->assertFailed();

        $this->assertSame(0, DB::table('crs_projects')->count());
    }

    public function test_a_missing_file_fails(): void
    {
        $this->artisan('crs:import-dump', ['path' => $this->dump.'.missing'])->assertFailed();
    }
}

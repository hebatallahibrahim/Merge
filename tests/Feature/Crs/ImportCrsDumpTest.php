<?php

declare(strict_types=1);

namespace Tests\Feature\Crs;

use App\Crs\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `users` VALUES
('1','baitulmaal','Admin','admin@crs.test','$2y$12$hash',NULL,NULL),
('2','baitulmaal','O\'Brien, Sara','sara@crs.test','$2y$12$hash','2026-08-12 06:58:05','2026-08-12 06:58:05');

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

DROP TABLE IF EXISTS `model_has_roles`;
CREATE TABLE `model_has_roles` (
  `role_id` bigint(20) unsigned NOT NULL,
  `model_type` varchar(255) NOT NULL,
  `model_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`role_id`,`model_id`,`model_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `model_has_roles` VALUES
('2','App\\Models\\User','1');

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

        // The clashing tables are renamed; the wells tables are left alone.
        $this->assertSame(2, DB::table('crs_users')->count());
        $this->assertSame(0, DB::table('users')->count());
        $this->assertSame(1, DB::table('crs_projects')->count());
        $this->assertSame(0, DB::table('projects')->count());

        // MySQL escapes come through as the original text.
        $this->assertSame("O'Brien, Sara", DB::table('crs_users')->where('id', 2)->value('name'));
        $project = DB::table('crs_projects')->first();
        $this->assertSame('Wells (phase 2), "Gaza"', $project->title);
        $this->assertSame("line one\nline two \\ done", $project->notes);

        // Stored class names point at the ported CRS models.
        $this->assertSame('App\\Crs\\Models\\User', DB::table('model_has_roles')->value('model_type'));
        $this->assertTrue(User::find(1)->hasRole('super_admin'));
    }

    public function test_fresh_replaces_the_crs_rows_instead_of_doubling_them(): void
    {
        $this->artisan('crs:import-dump', ['path' => $this->dump])->assertSuccessful();
        $this->artisan('crs:import-dump', ['path' => $this->dump, '--fresh' => true])->assertSuccessful();

        $this->assertSame(2, DB::table('crs_users')->count());
        $this->assertSame(1, DB::table('model_has_roles')->count());
    }

    public function test_a_missing_file_fails(): void
    {
        $this->artisan('crs:import-dump', ['path' => $this->dump.'.missing'])->assertFailed();
    }
}

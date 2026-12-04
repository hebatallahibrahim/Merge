<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The CRS dashboard PDF (CRS bf98594) asks each dashboard widget for its
 * figures. The wells pipeline card the merge adds to that dashboard has
 * none, and the PDF failed on it on the test copy (4 December 2026).
 */
class CrsDashboardPdfTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_crs_dashboard_downloads_as_a_pdf_with_the_wells_card_on_the_dashboard(): void
    {
        Role::findOrCreate('super_admin', 'web')->givePermissionTo(Permission::findOrCreate('View:Dashboard', 'web'));
        $user = User::factory()->create(['role' => null]);
        $user->assignRole('super_admin');

        $this->actingAs($user)->get('/crs/dashboard/pdf')->assertOk();
    }
}

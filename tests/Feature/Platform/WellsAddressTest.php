<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Enums\UserRole;
use App\Models\User;
use App\Platform\Module;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The wells module moved from /admin to /wells on 29 November 2026 (merge
 * mockup). Links already sent out still use /admin and must keep working.
 */
class WellsAddressTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_wells_module_lives_at_wells(): void
    {
        $this->withoutVite();

        $this->assertSame(url('/wells'), Module::Wells->url());
        $this->assertSame(url('/crs'), Module::Crs->url());

        $this->actingAs(User::factory()->create(['role' => UserRole::Operations]))
            ->get('/wells')
            ->assertOk();
    }

    public function test_an_old_admin_address_is_sent_to_the_same_page_under_wells(): void
    {
        $this->get('/admin')->assertRedirect('/wells')->assertStatus(301);
        $this->get('/admin/login')->assertRedirect('/wells/login');
        $this->get('/admin/projects/12/edit')->assertRedirect('/wells/projects/12/edit');
        $this->get('/admin/projects?filters[status][values][0]=drilling')
            ->assertRedirect('/wells/projects?filters%5Bstatus%5D%5Bvalues%5D%5B0%5D=drilling');
    }
}

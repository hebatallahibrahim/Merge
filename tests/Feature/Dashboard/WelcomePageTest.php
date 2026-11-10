<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The client asked on 10 November 2026 for Welcome in place of Dashboard. */
class WelcomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_home_page_says_welcome_and_not_dashboard(): void
    {
        $this->withoutVite();

        $this->actingAs(User::factory()->create(['role' => UserRole::Operations]))
            ->get('/admin')
            ->assertOk()
            ->assertSeeText('Welcome')
            ->assertSeeText('WMS Welcome')
            ->assertDontSeeText('Dashboard');
    }
}

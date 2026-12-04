<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\Auth\Login;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminLoginPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The panel theme is a Vite asset; tests must not need a build.
        $this->withoutVite();
    }

    public function test_the_login_page_uses_the_crs_layout(): void
    {
        $this->get('/wells/login')
            ->assertOk()
            ->assertSee('Remember Me')
            ->assertSee('images/slide1.jpg', escape: false);
    }

    public function test_a_user_can_sign_in_and_be_remembered(): void
    {
        $user = User::factory()->create([
            'password' => bcrypt('secret-pass-1'),
            'role' => UserRole::Administrator,
        ]);

        Livewire::test(Login::class)
            ->set('data.email', $user->email)
            ->set('data.password', 'secret-pass-1')
            ->set('data.remember', true)
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->remember_token);
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = User::factory()->create(['password' => bcrypt('secret-pass-1')]);

        Livewire::test(Login::class)
            ->set('data.email', $user->email)
            ->set('data.password', 'wrong')
            ->call('authenticate')
            ->assertHasErrors(['data.email']);

        $this->assertGuest();
    }
}

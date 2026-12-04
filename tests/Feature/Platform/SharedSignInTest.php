<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Enums\UserRole;
use App\Filament\Pages\Auth\Login;
use App\Http\Middleware\EnsureCanOpenModule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** One sign-in, the launcher and the switcher (merge day 3). */
class SharedSignInTest extends TestCase
{
    use RefreshDatabase;

    private function account(?UserRole $wells, ?string $crs = null, array $attributes = []): User
    {
        $user = User::factory()->create(['role' => $wells, ...$attributes]);

        if ($crs !== null) {
            Role::findOrCreate($crs, 'web')->givePermissionTo(Permission::findOrCreate('View:Dashboard', 'web'));
            $user->assignRole($crs);
        }

        return $user;
    }

    public function test_a_crs_only_account_signs_in_on_the_one_sign_in(): void
    {
        $user = $this->account(null, 'data_entry', ['password' => bcrypt('secret-pass-1')]);

        Livewire::test(Login::class)
            ->set('data.email', $user->email)
            ->set('data.password', 'secret-pass-1')
            ->call('authenticate')
            ->assertHasNoErrors()
            ->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
    }

    public function test_an_account_with_no_role_anywhere_cannot_sign_in(): void
    {
        $user = $this->account(null, null, ['password' => bcrypt('secret-pass-1')]);

        Livewire::test(Login::class)
            ->set('data.email', $user->email)
            ->set('data.password', 'secret-pass-1')
            ->call('authenticate')
            ->assertHasErrors(['data.email']);

        $this->assertGuest();
    }

    public function test_the_launcher_opens_the_only_module_straight_away(): void
    {
        $this->actingAs($this->account(UserRole::Operations))->get('/')->assertRedirect('/wells');
        $this->actingAs($this->account(null, 'reporter'))->get('/')->assertRedirect('/crs');
    }

    public function test_the_launcher_shows_both_modules_with_the_role_in_each(): void
    {
        $this->actingAs($this->account(UserRole::Operations, 'data_entry', ['name' => 'Heba Walid']))
            ->get('/')
            ->assertOk()
            ->assertSee('Heba')
            ->assertSee('CRS · Programmes')
            ->assertSee('Water Wells')
            ->assertSee('Data Entry')
            ->assertSee(UserRole::Operations->label())
            ->assertSee('href="'.url('/crs').'"', escape: false)
            ->assertSee('href="'.url('/wells').'"', escape: false);
    }

    // One panel per test: a panel's render hooks stay registered for the
    // rest of the test once it has served a request.
    public function test_the_switcher_shows_in_the_wells_for_someone_with_both(): void
    {
        $this->actingAs($this->account(UserRole::Administrator, 'super_admin'))
            ->get('/wells')->assertOk()->assertSee('Switch module')
            // Named tabs, the open module highlighted and the other a link.
            ->assertSee('<span class="platform-switch-tab is-current" aria-current="page">Water Wells</span>', escape: false)
            ->assertSee('href="'.url('/crs').'" class="platform-switch-tab"', escape: false);
    }

    public function test_the_switcher_shows_in_the_crs_for_someone_with_both(): void
    {
        $this->actingAs($this->account(UserRole::Administrator, 'super_admin'))
            ->get('/crs')->assertOk()->assertSee('Switch module')
            ->assertSee('<span class="platform-switch-tab is-current" aria-current="page">CRS</span>', escape: false)
            ->assertSee('href="'.url('/wells').'" class="platform-switch-tab"', escape: false);
    }

    public function test_the_switcher_is_hidden_with_one_module(): void
    {
        $this->actingAs($this->account(UserRole::Administrator))
            ->get('/wells')->assertOk()->assertDontSee('Switch module');
    }

    public function test_signing_in_with_no_access_left_lands_back_on_the_sign_in(): void
    {
        $this->actingAs($this->account(null))
            ->get('/')
            ->assertRedirect('/login')
            ->assertSessionHas('status');

        $this->assertGuest();
    }

    public function test_wells_print_and_file_routes_need_a_wells_role(): void
    {
        $guard = new EnsureCanOpenModule;
        $next = fn (): Response => new Response('ok');

        $request = Request::create('/wells/documents/1/file');
        $request->setUserResolver(fn () => $this->account(UserRole::Viewer));
        $this->assertSame('ok', $guard->handle($request, $next, 'admin')->getContent());

        $request->setUserResolver(fn () => $this->account(null, 'super_admin'));
        $this->expectException(HttpException::class);
        $guard->handle($request, $next, 'admin');
    }
}

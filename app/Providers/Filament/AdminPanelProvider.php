<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Dashboard;
use App\Platform\Search\PlatformSearchProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Shipped with the system rather than generated.
 *
 * The generator writes Filament/Admin/Resources, which does not match
 * where this system keeps its screens. A panel pointed at the wrong
 * directory finds no resources and fails while rendering, which is a
 * confusing way to discover a path mismatch.
 */
class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            // /wells, not /admin, so the address names the module (merge mockup).
            // Old /admin links are sent on by routes/web.php.
            ->path('wells')
            // One search across both modules, Ctrl K / Cmd K: see App\Platform\Search.
            ->globalSearch(PlatformSearchProvider::class)
            ->globalSearchKeyBindings(['mod+k'])
            // The one sign-in for both modules (the CRS panel has none of
            // its own), with the password reset the CRS sign-in had.
            ->login(Login::class)
            ->passwordReset()
            // Look and feel shared with the Baitulmaal CRS.
            ->brandName('Baitulmaal WMS')
            ->brandLogo(fn () => view('filament.components.brand-logo'))
            ->favicon(asset('images/logo-hexa.png'))
            ->sidebarWidth('15rem')
            ->darkMode(false)
            ->spa()
            ->colors([
                'primary' => [
                    50 => '#FFFDF0',
                    100 => '#FFF8C6',
                    200 => '#FFF18A',
                    300 => '#FFE64D',
                    400 => '#FFD61A',
                    500 => '#FFC200',
                    600 => '#E6AF00',
                    700 => '#B38800',
                    800 => '#806100',
                    900 => '#4D3B00',
                    950 => '#261D00',
                ],
            ])
            ->navigationGroups([
                // Last in the side menu, at the client's request of 28 November 2026
                // ("WMS UI edits"): the settings screens, unchanged, under one name.
                NavigationGroup::make('System Settings'),
            ])
            // The bell in the top bar. Polled rather than broadcast: the
            // host has no websocket server. Every 10 seconds, because at 30
            // the team took a notification that had not shown yet for one
            // that needed a page refresh.
            ->databaseNotifications()
            ->databaseNotificationsPolling('10s')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->renderHook(
                PanelsRenderHook::SIDEBAR_FOOTER,
                fn (): View => view('filament.partials.sidebar-logout'),
            )
            // Gmail-style menu: the button before the logo, and the saved
            // open/closed choice applied before the page paints.
            ->renderHook(
                PanelsRenderHook::TOPBAR_LOGO_BEFORE,
                fn (): View => view('filament.partials.nav-toggle'),
            )
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                // Again after each in-app navigation, which swaps the page
                // without a reload and drops the class.
                fn (): string => '<script>(function(){function a(){try{document.documentElement.classList.toggle("wms-nav-open",localStorage.getItem("wms-nav-open")==="1")}catch(e){}}a();document.addEventListener("livewire:navigated",a)})();</script>',
            )
            ->renderHook(
                PanelsRenderHook::TOPBAR_LOGO_AFTER,
                fn (): View => view('filament.partials.back-button'),
            )
            // "Water Wells | CRS" by the logo, the same in both modules.
            ->renderHook(
                PanelsRenderHook::TOPBAR_LOGO_AFTER,
                fn (): View => view('platform.module-switcher'),
            )
            // The CRS dashboard's top bar (client design, 24 November 2026):
            // "Main menu / group" by the logo, the black menu bar in the
            // middle, and a greeting by the avatar. The side menu stays.
            ->renderHook(
                PanelsRenderHook::TOPBAR_LOGO_AFTER,
                fn (): View => view('filament.partials.menu-trail'),
            )
            // At the end of the bar, as the CRS has it: the search and avatar
            // box is kept as it is between in-app page changes, so a menu
            // inside it went on showing the page it was first drawn on.
            ->renderHook(
                PanelsRenderHook::TOPBAR_END,
                fn (): View => view('filament.partials.top-menu'),
            )
            ->renderHook(
                PanelsRenderHook::USER_MENU_BEFORE,
                fn (): View => view('filament.partials.user-greeting'),
            )
            ->discoverResources(
                in: app_path('Filament/Resources'),
                for: 'App\Filament\Resources'
            )
            ->discoverPages(
                in: app_path('Filament/Pages'),
                for: 'App\Filament\Pages'
            )
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(
                in: app_path('Filament/Widgets'),
                for: 'App\Filament\Widgets'
            )
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}

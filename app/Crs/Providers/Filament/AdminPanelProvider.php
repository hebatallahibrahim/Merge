<?php

namespace App\Crs\Providers\Filament;

use App\Crs\Filament\Pages\Auth\CustomLogin;
use App\Crs\Filament\Pages\Auth\CustomRequestPassword;
use App\Crs\Filament\Pages\Auth\CustomResetPassword;
use App\Crs\Filament\Pages\Auth\Login;
use App\Crs\Filament\Pages\Dashboard;
use App\Crs\Filament\Pages\MenuSettings;
use App\Crs\Filament\Pages\UserManagement;
use App\Crs\Filament\Pages\Welcome;
use App\Crs\Filament\Resources\ProjectResource\Pages\ListProjects;
use App\Crs\Filament\Resources\ProjectResource\Widgets\ProjectOverview;
use App\Crs\Filament\Support\Actions\ChangeProfilePhotoAction;
use App\Crs\Filament\Widgets\Dashboard\BeneficiariesGrowthWidget;
use App\Crs\Filament\Widgets\Dashboard\CashByCategoryWidget;
use App\Crs\Filament\Widgets\Dashboard\CashFundsGrowthWidget;
use App\Crs\Filament\Widgets\Dashboard\CategoryBreakdownWidget;
use App\Crs\Filament\Widgets\Dashboard\ComplianceAlertsWidget;
use App\Crs\Filament\Widgets\Dashboard\CostPerPersonWidget;
use App\Crs\Filament\Widgets\Dashboard\FinancialSummaryByTypeWidget;
use App\Crs\Filament\Widgets\Dashboard\InKindGrowthWidget;
use App\Crs\Filament\Widgets\Dashboard\KeyFiguresWidget;
use App\Crs\Filament\Widgets\Dashboard\ProgramFinancialKpiWidget;
use App\Crs\Filament\Widgets\Dashboard\ProgramImpactKpiWidget;
use App\Crs\Filament\Widgets\Dashboard\ProgramMapWidget;
use App\Crs\Filament\Widgets\Dashboard\ProgramStatusChartWidget;
use App\Crs\Filament\Widgets\Dashboard\ProgramStatusKpiWidget;
use App\Crs\Filament\Widgets\Dashboard\RecentProgramsWidget;
use App\Crs\Filament\Widgets\Dashboard\SectorOverviewWidget;
use App\Crs\Filament\Widgets\Dashboard\TotalAidGrowthWidget;
use App\Crs\Filament\Widgets\DashboardNavigationLinks;
use App\Crs\Filament\Widgets\GuidanceWidget;
use App\Crs\Http\Middleware\InitializeTenantFromUser;
use App\Crs\Livewire\AdminDatabaseNotifications;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentView;
use Filament\Actions\Action;
use Filament\Tables\View\TablesRenderHook;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $closeUserMenu = [
            'x-on:click.capture' => 'close(); getTrigger()?.focus({ preventScroll: true })',
        ];

        return $panel
            ->id('crs')
            ->path('crs')
            // One search across both modules, Ctrl K / Cmd K: see App\Platform\Search.
            ->globalSearch(\App\Platform\Search\PlatformSearchProvider::class)
            ->globalSearchKeyBindings(['mod+k'])
            ->bootUsing(function (): void {
                // CRS forms lay every group out full width. Set here, not app-wide,
                // so the wells forms keep their own layout.
                Fieldset::configureUsing(fn (Fieldset $fieldset) => $fieldset->columnSpanFull());
                Grid::configureUsing(fn (Grid $grid) => $grid->columnSpanFull());
                Section::configureUsing(fn (Section $section) => $section->columnSpanFull());
            })
            ->userMenuItems([
                fn () => Action::make('viewProfilePhoto')
                    ->label('View profile photo')
                    ->icon('heroicon-o-photo')
                    ->extraAttributes($closeUserMenu)
                    ->visible(fn (): bool => filled(auth()->user()?->getFilamentAvatarUrl()))
                    ->dispatch('open-profile-avatar', fn (): array => [
                        'name' => auth()->user()?->name,
                        'url' => auth()->user()?->getAvatarPreviewUrl(),
                    ]),
                fn () => ChangeProfilePhotoAction::make()->extraAttributes($closeUserMenu, merge: true),
            ])
            ->sidebarWidth('15rem')
            ->favicon(asset('crs-assets/logo-hexa.png'))
            ->brandName('Baitulmaal')
            ->brandLogo(fn() => view('crs.filament.components.brand-logo'))
            // ->brandLogoHeight('3rem')
            ->darkMode(false)
            ->spa()
            ->spaUrlExceptions(fn (): array => [route('dashboard.pdf') . '*'])
            // ->sidebarCollapsibleOnDesktop()
            ->colors([
                'primary' => [
                    50 => '#FFFDF0',
                    100 => '#FFF8C6',
                    200 => '#FFF18A',
                    300 => '#FFE64D',
                    400 => '#FFD61A',
                    500 => '#FFC200', // Exact golden-yellow from design
                    600 => '#E6AF00',
                    700 => '#B38800',
                    800 => '#806100',
                    900 => '#4D3B00',
                    950 => '#261D00',
                ],
            ])
            ->navigationGroups([
                NavigationGroup::make('MAIN')->collapsible(false),

                NavigationGroup::make('MENU SETTINGS')->collapsible(false),
            ])
            ->homeUrl('/crs')
            ->discoverClusters(in: app_path('Crs/Filament/Clusters'), for: 'App\\Crs\\Filament\\Clusters')
            ->discoverResources(in: app_path('Crs/Filament/Resources'), for: 'App\\Crs\\Filament\\Resources')
            ->discoverPages(in: app_path('Crs/Filament/Pages'), for: 'App\\Crs\\Filament\\Pages')
            ->viteTheme('resources/css/filament/crs/theme.css')
            ->plugins([
                FilamentShieldPlugin::make(),
            ])
            ->pages([
                Dashboard::class,
                    // UserManagement::class,
                MenuSettings::class,
            ])
            ->widgets([
                    // ProjectOverview::class,
                    // GuidanceWidget::class,
                    // ComplianceAlertsWidget::class,
                    // FinancialSummaryByTypeWidget::class,
                    // RecentProgramsWidget::class,
                    // CategoryBreakdownWidget::class,
                    // ProgramFinancialKpiWidget::class,
                    // ProgramStatusKpiWidget::class,
                    // ProgramImpactKpiWidget::class,

                KeyFiguresWidget::class,

                BeneficiariesGrowthWidget::class,
                CashFundsGrowthWidget::class,
                InKindGrowthWidget::class,

                ProgramStatusChartWidget::class,
                TotalAidGrowthWidget::class,
                CostPerPersonWidget::class,

                SectorOverviewWidget::class,

                ProgramMapWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                    // InitializeTenantFromUser::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ]) // removed isPersistence: true
            ->authMiddleware([
                Authenticate::class,
            ])
            // ->renderHook(
            //     'panels::body.end',
            //     fn() => request()->routeIs('filament.crs.auth.login') ? view('crs.filament.hooks.login-style') : ''
            // )
            // ->renderHook(
            //     'panels::head.end',
            //     fn() => new HtmlString('<style>.fi-dashboard-page .fi-header-heading{font-size:0 !important}.fi-dashboard-page .fi-header-heading::after{content:"Account Settings";font-size:1.875rem;font-weight:700;color:inherit;display:block}</style>')
            // )
            ->renderHook(
                'panels::body.start',
                fn() => view('crs.filament.hooks.tenant-context-banner'),
            )
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn(): string => '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.css">
                      <script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.js"></script>',
                scopes: ListProjects::class,
            )
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => '<link rel="stylesheet" href="' . e(Vite::asset('resources/css/filament/crs/program-map.css')) . '">',
                scopes: Dashboard::class,
            )
            ->renderHook(
                PanelsRenderHook::SIDEBAR_FOOTER,
                fn(): string => view('crs.filament.partials.sidebar-logout')->render(),
            )->renderHook(
                TablesRenderHook::TOOLBAR_SEARCH_AFTER,
                fn(): string => view('crs.filament.partials.date-picker')->render(),
                scopes: ListProjects::class,
            )->renderHook(
                PanelsRenderHook::TOPBAR_LOGO_AFTER,
                fn(): View => view('crs.filament.partials.back-button')
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn(): string => view('components.crs.layouts.global-table-scrollbar')->render()
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): View => view('crs.filament.partials.user-avatar-preview'),
            )
            ->renderHook(
                PanelsRenderHook::TOPBAR_LOGO_BEFORE,
                fn(): string => view('crs.filament.components.sidebar-button')->render()
            )
            // ->renderHook(
            //     PanelsRenderHook::SIDEBAR_START,
            //     fn(): string => view('crs.filament.components.sidebar-button')->render()
            // )
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn() => view('crs.filament.components.sidebar-pin-script')->render()
            )
            ->renderHook(
                PanelsRenderHook::TOPBAR_END,
                fn(): View => view('crs.filament.components.module-menu'),
            )
            // "Water Wells | CRS" by the logo, the same in both modules (one sign-in).
            ->renderHook(
                PanelsRenderHook::TOPBAR_LOGO_AFTER,
                fn (): View => view('platform.module-switcher'),
            )
            ->databaseNotifications(livewireComponent: AdminDatabaseNotifications::class)
            ->databaseNotificationsPolling('15s')
        ;

    }


}

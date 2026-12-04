<?php

namespace App\Crs\Providers;

use App\Crs\Filament\Widgets\SystemSettingsWidgets;
use App\Crs\Filament\Widgets\TenantOverview;
use App\Crs\Filament\Widgets\UserManagementWidgets;
use App\Crs\Listeners\LogSuccessfulLogin;
use App\Crs\Listeners\LogSuccessfulLogout;
use App\Crs\Models\Project;
use App\Crs\Policies\ProjectPolicy;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;
use Google\Client;
use Google\Service\Drive;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\ServiceProvider;
use League\Flysystem\Filesystem;
use Livewire\Livewire;
use Masbug\Flysystem\GoogleDriveAdapter;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Field::macro('markOptional', function (bool|Closure $condition = true) {
            /** @var Field $this */
            return $this
                ->hint(fn() => value($condition) ? '( optional )' : null)
                ->hintColor('gray')
                ->required(fn() => !value($condition));
        });


        // $this->app->bind(DatabaseManager::class, function ($app) {
        //     return new class ($app, $app['db'], $app['config']) extends DatabaseManager {
        //         public function createTenantConnection(TenantWithDatabase $tenant)
        //         {
        //             $this->config['database.connections.tenant'] = array_merge(
        //                 config('database.connections.tenant') ?? [],
        //                 [
        //                     'driver' => 'mysql',
        //                     'host' => env('DB_HOST', '127.0.0.1'),
        //                     'port' => env('DB_PORT', '3306'),
        //                     'database' => 'u277399610_u277399610_ten',
        //                     'username' => env('TENANT_DB_USERNAME'),
        //                     'password' => env('TENANT_DB_PASSWORD'),
        //                     'charset' => 'utf8mb4',
        //                     'collation' => 'utf8mb4_unicode_ci',
        //                     'prefix' => '',
        //                     'strict' => true,
        //                 ]
        //             );
        //         }
        //     };
        // });
    }

    public function boot(): void
    {
        Storage::extend('google', function ($app, $config) {
            $credentials = json_decode(file_get_contents($config['credentialsFilePath']), true);
            $client = new Client;
            $client->setAuthConfig($credentials);
            $client->addScope(Drive::DRIVE);
            $service = new Drive($client);
            $adapter = new GoogleDriveAdapter($service, $config['folderId'], [
                'useHasTeamDrive' => false,
            ]);
            $driver = new Filesystem($adapter);

            return new FilesystemAdapter($driver, $adapter);
        });
        Event::listen(Login::class, LogSuccessfulLogin::class);
        Event::listen(Logout::class, LogSuccessfulLogout::class);
        // Livewire::component('app.filament.widgets.tenant-overview', TenantOverview::class);
        Livewire::component('app.filament.widgets.user-management-widgets', UserManagementWidgets::class);
        Livewire::component('app.filament.widgets.user-management', UserManagementWidgets::class);
        Livewire::component('app.filament.widgets.system-settings-widgets', SystemSettingsWidgets::class);
        // DatabaseConfig::generateDatabaseNamesUsing(function ($tenant) {
        //     return 'u277399610_u277399610_ten';
        // });

        // Full-width form groups are set by the CRS panel itself (bootUsing).

        Table::configureUsing(static function (Table $table): void {
            $table->filtersFormMaxHeight(static fn (): ?string => $table->getFiltersLayout() === FiltersLayout::Dropdown
                ? 'min(30rem, 55dvh, var(--table-filters-available-height, 55dvh))'
                : null);

            $table->filtersTriggerAction(static function (Action $action) use ($table): Action {
                if ($table->getFiltersLayout() !== FiltersLayout::Dropdown) {
                    return $action;
                }

                return $action
                    ->button()
                    ->label(__('filament-tables::table.filters.heading'))
                    ->badgeColor('warning')
                    ->extraAttributes(static fn (): array => [
                        'class' => 'table-filters-trigger',
                        'data-filters-active' => $table->isFiltered() ? 'true' : 'false',
                        'x-data' => <<<'JS'
                            {
                                updateFilterHeight() {
                                    const dropdown = this.$el.closest('.fi-ta-filters-dropdown');
                                    if (!dropdown) return;

                                    // Leave 8px below the trigger and 12px below the panel.
                                    const height = Math.max(0, document.documentElement.clientHeight - this.$el.getBoundingClientRect().bottom - 20);
                                    dropdown.style.setProperty('--table-filters-available-height', height + 'px');
                                    dropdown.classList.add('fi-fixed-positioning-context');
                                },
                            }
                            JS,
                        'x-init' => 'updateFilterHeight()',
                        'x-on:pointerdown' => 'updateFilterHeight()',
                        'x-on:keydown.enter' => 'updateFilterHeight()',
                        'x-on:keydown.space' => 'updateFilterHeight()',
                        'x-on:resize.window' => 'updateFilterHeight()',
                        'x-on:scroll.window.passive' => 'updateFilterHeight()',
                    ]);
            });
        });
    }
}

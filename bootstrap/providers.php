<?php

use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\IntegrationServiceProvider;

return [
    AppServiceProvider::class,
    AdminPanelProvider::class,
    IntegrationServiceProvider::class,
    // The CRS module (Baitulmaal programmes), served at /crs.
    App\Crs\Providers\AppServiceProvider::class,
    App\Crs\Providers\Filament\AdminPanelProvider::class,
];

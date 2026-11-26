<?php

declare(strict_types=1);

namespace App\Crs\Filament\Resources\Roles\Pages;

use App\Crs\Filament\Resources\Roles\RoleResource;
use App\Crs\Filament\Support\ActionBars\Presets\ResetTableSearchAction;
use App\Crs\Filament\Support\Pages\Concerns\HasPageChrome;
use App\Crs\Filament\Traits\HasCustomBreadcrumbs;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListRoles extends ListRecords
{
    use HasPageChrome;
    use HasCustomBreadcrumbs;
    protected static string $resource = RoleResource::class;

    protected function getActions(): array
    {
        return [
            CreateAction::make()->icon('heroicon-o-shield-check'),
            ResetTableSearchAction::make(),
        ];
    }
}

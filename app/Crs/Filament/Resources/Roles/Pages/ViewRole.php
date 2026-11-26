<?php

declare(strict_types=1);

namespace App\Crs\Filament\Resources\Roles\Pages;

use App\Crs\Filament\Resources\Roles\RoleResource;
use App\Crs\Filament\Support\Pages\Concerns\HasPageChrome;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewRole extends ViewRecord
{
    use HasPageChrome;
    protected static string $resource = RoleResource::class;

    protected function getActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}

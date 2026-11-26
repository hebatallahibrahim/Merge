<?php

namespace App\Crs\Filament\Resources\UserResource\Pages;

use Filament\Actions\DeleteAction;
use App\Crs\Filament\Resources\UserResource;
use App\Crs\Filament\Traits\HasCustomBreadcrumbs;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    use HasCustomBreadcrumbs;
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}

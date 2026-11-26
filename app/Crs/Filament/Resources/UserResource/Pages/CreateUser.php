<?php

namespace App\Crs\Filament\Resources\UserResource\Pages;

use App\Crs\Filament\Resources\UserResource;
use App\Crs\Filament\Traits\HasCustomBreadcrumbs;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    use HasCustomBreadcrumbs;
    protected static string $resource = UserResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');

    }

    // protected function mutateFormDataBeforeCreate(array $data): array
    // {
    //     if (auth()->user()->tenant_id && empty($data['tenant_id'])) {
    //         $data['tenant_id'] = auth()->user()->tenant_id;
    //     }

    //     return $data;
    // }
}

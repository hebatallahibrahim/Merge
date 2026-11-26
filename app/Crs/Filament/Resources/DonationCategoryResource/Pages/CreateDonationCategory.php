<?php

namespace App\Crs\Filament\Resources\DonationCategoryResource\Pages;

use App\Crs\Filament\Resources\DonationCategoryResource;
use Filament\Resources\Pages\CreateRecord;

class CreateDonationCategory extends CreateRecord
{
    protected static string $resource = DonationCategoryResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}

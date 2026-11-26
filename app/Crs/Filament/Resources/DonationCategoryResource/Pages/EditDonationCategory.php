<?php

namespace App\Crs\Filament\Resources\DonationCategoryResource\Pages;

use Filament\Actions\DeleteAction;
use App\Crs\Filament\Resources\DonationCategoryResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditDonationCategory extends EditRecord
{
    protected static string $resource = DonationCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}

<?php

namespace App\Crs\Filament\Resources\BeneficiaryTypeResource\Pages;

use Filament\Actions\DeleteAction;
use App\Crs\Filament\Resources\BeneficiaryTypeResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditBeneficiaryType extends EditRecord
{
    protected static string $resource = BeneficiaryTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}

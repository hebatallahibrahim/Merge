<?php

namespace App\Crs\Filament\Resources\BeneficiaryTypeResource\Pages;

use App\Crs\Filament\Resources\BeneficiaryTypeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateBeneficiaryType extends CreateRecord
{
    protected static string $resource = BeneficiaryTypeResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}

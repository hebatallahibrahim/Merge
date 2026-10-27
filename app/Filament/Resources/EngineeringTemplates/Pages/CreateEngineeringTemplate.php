<?php

declare(strict_types=1);

namespace App\Filament\Resources\EngineeringTemplates\Pages;

use App\Filament\Resources\EngineeringTemplates\EngineeringTemplateResource;
use App\Filament\Resources\EngineeringTemplates\Schemas\EngineeringTemplateForm;
use Filament\Resources\Pages\CreateRecord;

class CreateEngineeringTemplate extends CreateRecord
{
    protected static string $resource = EngineeringTemplateResource::class;

    /** @var array<int, int> */
    private array $wellTypeIds = [];

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->wellTypeIds = array_map('intval', (array) ($data['well_type_ids'] ?? []));
        unset($data['well_type_ids']);

        return $data;
    }

    protected function afterCreate(): void
    {
        EngineeringTemplateForm::makeDefaultFor($this->record, $this->wellTypeIds);
    }
}

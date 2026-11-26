<?php

declare(strict_types=1);

namespace App\Filament\Resources\EngineeringTemplates\Pages;

use App\Filament\Resources\EngineeringTemplates\EngineeringTemplateResource;
use App\Filament\Resources\EngineeringTemplates\Schemas\EngineeringTemplateForm;
use App\Filament\Support\EditToolbar;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditEngineeringTemplate extends EditRecord
{
    use EditToolbar;

    protected static string $resource = EngineeringTemplateResource::class;

    /** @var array<int, int> */
    private array $wellTypeIds = [];

    protected function getHeaderActions(): array
    {
        return [...$this->editToolbarActions(), DeleteAction::make()];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['well_type_ids'] = $this->record->wellTypes()->pluck('id')->all();

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->wellTypeIds = array_map('intval', (array) ($data['well_type_ids'] ?? []));
        unset($data['well_type_ids']);

        return $data;
    }

    protected function afterSave(): void
    {
        EngineeringTemplateForm::makeDefaultFor($this->record, $this->wellTypeIds);
    }
}

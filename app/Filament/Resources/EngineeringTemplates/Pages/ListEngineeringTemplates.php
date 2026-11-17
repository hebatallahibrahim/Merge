<?php

declare(strict_types=1);

namespace App\Filament\Resources\EngineeringTemplates\Pages;

use App\Filament\Resources\EngineeringTemplates\EngineeringTemplateResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListEngineeringTemplates extends ListRecords
{
    protected static string $resource = EngineeringTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}

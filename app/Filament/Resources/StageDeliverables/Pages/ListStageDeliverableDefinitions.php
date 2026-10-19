<?php

declare(strict_types=1);

namespace App\Filament\Resources\StageDeliverables\Pages;

use App\Filament\Resources\StageDeliverables\StageDeliverableDefinitionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStageDeliverableDefinitions extends ListRecords
{
    protected static string $resource = StageDeliverableDefinitionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New deliverable'),
        ];
    }
}

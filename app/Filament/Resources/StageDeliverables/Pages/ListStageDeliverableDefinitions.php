<?php

declare(strict_types=1);

namespace App\Filament\Resources\StageDeliverables\Pages;

use App\Filament\Resources\StageDeliverables\StageDeliverableDefinitionResource;
use Filament\Resources\Pages\ListRecords;

class ListStageDeliverableDefinitions extends ListRecords
{
    protected static string $resource = StageDeliverableDefinitionResource::class;
}

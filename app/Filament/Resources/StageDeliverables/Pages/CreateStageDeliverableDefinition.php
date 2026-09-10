<?php

declare(strict_types=1);

namespace App\Filament\Resources\StageDeliverables\Pages;

use App\Filament\Resources\StageDeliverables\StageDeliverableDefinitionResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStageDeliverableDefinition extends CreateRecord
{
    protected static string $resource = StageDeliverableDefinitionResource::class;
}

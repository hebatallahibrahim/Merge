<?php

declare(strict_types=1);

namespace App\Filament\Resources\StageDeliverables\Pages;

use App\Filament\Resources\StageDeliverables\StageDeliverableDefinitionResource;
use App\Filament\Support\EditToolbar;
use Filament\Resources\Pages\EditRecord;

class EditStageDeliverableDefinition extends EditRecord
{
    use EditToolbar;

    protected static string $resource = StageDeliverableDefinitionResource::class;
}

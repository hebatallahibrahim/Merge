<?php

namespace App\Crs\Filament\Resources\GoalResource\Pages;

use Filament\Actions\DeleteAction;
use App\Crs\Filament\Resources\GoalResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditGoal extends EditRecord
{
    protected static string $resource = GoalResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}

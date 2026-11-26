<?php

namespace App\Crs\Filament\Resources\GoalResource\Pages;

use App\Crs\Filament\Resources\GoalResource;
use Filament\Resources\Pages\CreateRecord;

class CreateGoal extends CreateRecord
{
    protected static string $resource = GoalResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}

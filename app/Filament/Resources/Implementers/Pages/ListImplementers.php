<?php

declare(strict_types=1);

namespace App\Filament\Resources\Implementers\Pages;

use App\Filament\Resources\Implementers\ImplementerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListImplementers extends ListRecords
{
    protected static string $resource = ImplementerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New Partner'),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources\StageDurations\Pages;

use App\Filament\Resources\StageDurations\StageDurationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

/** A short list, edited in place: no separate create and edit pages. */
class ManageStageDurations extends ManageRecords
{
    protected static string $resource = StageDurationResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New duration')];
    }
}

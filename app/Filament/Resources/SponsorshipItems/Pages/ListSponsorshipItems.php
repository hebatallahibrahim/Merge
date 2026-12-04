<?php

declare(strict_types=1);

namespace App\Filament\Resources\SponsorshipItems\Pages;

use App\Filament\Resources\SponsorshipItems\SponsorshipItemResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSponsorshipItems extends ListRecords
{
    protected static string $resource = SponsorshipItemResource::class;

    protected static ?string $title = 'Donation Form Items';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New Donation Form Item'),
        ];
    }
}

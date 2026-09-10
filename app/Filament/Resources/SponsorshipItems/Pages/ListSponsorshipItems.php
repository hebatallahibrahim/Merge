<?php

declare(strict_types=1);

namespace App\Filament\Resources\SponsorshipItems\Pages;

use App\Filament\Resources\SponsorshipItems\SponsorshipItemResource;
use Filament\Resources\Pages\ListRecords;

class ListSponsorshipItems extends ListRecords
{
    protected static string $resource = SponsorshipItemResource::class;
}

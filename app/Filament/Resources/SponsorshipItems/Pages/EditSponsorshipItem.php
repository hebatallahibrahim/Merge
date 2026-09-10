<?php

declare(strict_types=1);

namespace App\Filament\Resources\SponsorshipItems\Pages;

use App\Filament\Resources\SponsorshipItems\SponsorshipItemResource;
use Filament\Resources\Pages\EditRecord;

class EditSponsorshipItem extends EditRecord
{
    protected static string $resource = SponsorshipItemResource::class;
}

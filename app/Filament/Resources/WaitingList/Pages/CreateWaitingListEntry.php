<?php

declare(strict_types=1);

namespace App\Filament\Resources\WaitingList\Pages;

use App\Filament\Resources\WaitingList\WaitingListEntryResource;
use Filament\Resources\Pages\CreateRecord;

class CreateWaitingListEntry extends CreateRecord
{
    protected static string $resource = WaitingListEntryResource::class;
}

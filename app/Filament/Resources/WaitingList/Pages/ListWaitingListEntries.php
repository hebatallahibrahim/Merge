<?php

declare(strict_types=1);

namespace App\Filament\Resources\WaitingList\Pages;

use App\Filament\Resources\WaitingList\WaitingListEntryResource;
use Filament\Resources\Pages\ListRecords;

class ListWaitingListEntries extends ListRecords
{
    protected static string $resource = WaitingListEntryResource::class;
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources\WaitingList\Pages;

use App\Filament\Resources\WaitingList\WaitingListEntryResource;
use App\Filament\Support\EditToolbar;
use Filament\Resources\Pages\EditRecord;

class EditWaitingListEntry extends EditRecord
{
    use EditToolbar;

    protected static string $resource = WaitingListEntryResource::class;
}

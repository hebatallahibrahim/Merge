<?php

declare(strict_types=1);

namespace App\Filament\Resources\Implementers\Pages;

use App\Filament\Resources\Implementers\ImplementerResource;
use Filament\Resources\Pages\EditRecord;

class EditImplementer extends EditRecord
{
    protected static string $resource = ImplementerResource::class;

    /** A partner saved with no country yet gets its code once it has one. */
    protected function afterSave(): void
    {
        $this->record->ensureCode();
    }
}

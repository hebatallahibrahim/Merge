<?php

declare(strict_types=1);

namespace App\Filament\Resources\Implementers\Pages;

use App\Filament\Resources\Implementers\ImplementerResource;
use Filament\Resources\Pages\CreateRecord;

class CreateImplementer extends CreateRecord
{
    protected static string $resource = ImplementerResource::class;

    /** The code carries the partner's country, which is saved by now. */
    protected function afterCreate(): void
    {
        $this->record->ensureCode();
    }
}

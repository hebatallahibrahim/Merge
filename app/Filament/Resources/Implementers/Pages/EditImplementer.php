<?php

declare(strict_types=1);

namespace App\Filament\Resources\Implementers\Pages;

use App\Filament\Resources\Implementers\ImplementerResource;
use App\Filament\Resources\Implementers\Widgets\PartnerPerformance;
use App\Filament\Support\EditToolbar;
use Filament\Resources\Pages\EditRecord;

class EditImplementer extends EditRecord
{
    use EditToolbar;

    protected static string $resource = ImplementerResource::class;

    protected function getFooterWidgets(): array
    {
        return [PartnerPerformance::class];
    }

    /** A partner saved with no country yet gets its code once it has one. */
    protected function afterSave(): void
    {
        $this->record->ensureCode();
    }
}

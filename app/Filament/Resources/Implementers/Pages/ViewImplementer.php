<?php

declare(strict_types=1);

namespace App\Filament\Resources\Implementers\Pages;

use App\Filament\Resources\Implementers\ImplementerResource;
use App\Filament\Resources\Implementers\Widgets\PartnerPerformance;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

/**
 * The partner's profile (the client's Operations workflow, 28 November
 * 2026, Screen 03 "Partner Details / View Profile"): its details and the
 * wells it has been assigned, without going round by the Projects list.
 */
class ViewImplementer extends ViewRecord
{
    protected static string $resource = ImplementerResource::class;

    protected function getHeaderActions(): array
    {
        return [EditAction::make()->icon('heroicon-o-pencil-square')];
    }

    protected function getFooterWidgets(): array
    {
        return [PartnerPerformance::class];
    }
}

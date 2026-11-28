<?php

declare(strict_types=1);

namespace App\Filament\Resources\Donations\Pages;

use App\Filament\Resources\Donations\DonationResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

/**
 * A gift, read only, with the wells it pays for underneath. Finance and
 * Donor Care review donations here without changing the donor's record
 * (the client's Finance workflow, 28 November 2026); whoever runs projects
 * still edits it.
 */
class ViewDonation extends ViewRecord
{
    protected static string $resource = DonationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->icon('heroicon-o-pencil-square'),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources\Donations\Pages;

use App\Filament\Resources\Donations\DonationResource;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateDonation extends CreateRecord
{
    protected static string $resource = DonationResource::class;

    /**
     * The form item decides whether the gift opens projects. Without one
     * nothing is offered, and QA saved a gift of two wells that silently
     * opened none, so say so.
     */
    protected function afterCreate(): void
    {
        if ($this->getRecord()->sponsorship_item_id === null) {
            Notification::make()
                ->warning()
                ->title('No donation form item chosen')
                ->body('Projects are only created for a gift with a form item. Edit the gift to set one.')
                ->persistent()
                ->send();
        }
    }
}

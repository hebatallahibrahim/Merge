<?php

declare(strict_types=1);

namespace App\Filament\Resources\Donations\Pages;

use App\Filament\Resources\Donations\DonationResource;
use App\Filament\Resources\Donations\DonorCareActions;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Livewire\Attributes\On;

/**
 * One gift and its donor (Donor Care's Screen 02, 28 November 2026): the
 * donor's details, the wells the gift paid for, and every email and note,
 * with Send email and Add note at hand. Finance reads the same page.
 */
class ViewDonation extends ViewRecord
{
    protected static string $resource = DonationResource::class;

    public function getTitle(): string
    {
        return (string) $this->getRecord()->reference;
    }

    protected function getHeaderActions(): array
    {
        $refresh = fn () => $this->refreshDonation();

        return [
            DonorCareActions::sendEmail(fn () => $this->getRecord(), $refresh),
            DonorCareActions::addNote(fn () => $this->getRecord(), $refresh),
            DonorCareActions::editContact(fn () => $this->getRecord(), $refresh),
            EditAction::make()->icon('heroicon-o-pencil-square'),
        ];
    }

    /** The Communication tab announces what it added, so the status shows at once. */
    #[On('donation-updated')]
    public function refreshDonation(): void
    {
        $this->getRecord()->refresh();
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources\Donations\Pages;

use App\Domain\Donation\Models\Donation;
use App\Filament\Resources\Donations\DonationResource;
use App\Filament\Support\DonorEmail;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

/**
 * A gift, read only, with the donor's communication history and the wells
 * it pays for underneath. Finance and Donor Care review donations here
 * without changing the donor's record (the client's workflows of 28
 * November 2026); whoever runs projects still edits it.
 *
 * It is also Donor Care's donor page: Send Email and Add Communication
 * Note are its quick actions.
 */
class ViewDonation extends ViewRecord
{
    protected static string $resource = DonationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DonorEmail::sendAction('sendEmail', fn (): Donation => $this->getRecord(), after: fn () => $this->recorded()),
            DonorEmail::noteAction('addNote', fn (): Donation => $this->getRecord(), after: fn () => $this->recorded()),
            // Operations' request to Donor Care for a detail from the donor.
            DonorEmail::askAction('askDonorCare', fn (): Donation => $this->getRecord(), after: fn () => $this->recorded()),
            EditAction::make()->icon('heroicon-o-pencil-square'),
        ];
    }

    /** The history tab reloads, and the status shown above follows the email. */
    private function recorded(): void
    {
        $this->getRecord()->refresh();
        $this->refreshFormData(['communication_status']);
        $this->dispatch('donor-communication-recorded');
    }
}

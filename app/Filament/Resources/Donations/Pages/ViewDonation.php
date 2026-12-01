<?php

declare(strict_types=1);

namespace App\Filament\Resources\Donations\Pages;

use App\Domain\Donation\Models\Donation;
use App\Filament\Resources\Donations\DonationResource;
use App\Filament\Support\DonorEmail;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

/**
 * A gift as the client drew it for Donor Care (28 November 2026, Screen
 * 02): a summary bar, the gift, the donor and the communication with its
 * next follow-up, and tabs for the wells, the whole history and the
 * documents. Finance reviews donations here too, without changing the
 * donor's record; whoever runs projects still edits it.
 *
 * Send Email (its own page), Add Communication Note and Ask Donor Care
 * are its quick actions.
 */
class ViewDonation extends ViewRecord
{
    protected static string $resource = DonationResource::class;

    /** Tabs: this page's own content first, then the wells, history and documents. */
    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): ?string
    {
        return 'Donation Information';
    }

    public function getContentTabIcon(): ?string
    {
        return 'heroicon-o-information-circle';
    }

    public function getTitle(): string
    {
        return 'Donation Details';
    }

    protected function getHeaderActions(): array
    {
        return [
            DonorEmail::sendAction('sendEmail', fn (): Donation => $this->getRecord()),
            DonorEmail::noteAction('addNote', fn (): Donation => $this->getRecord(), after: fn () => $this->recorded()),
            // Operations' request to Donor Care for a detail from the donor.
            DonorEmail::askAction('askDonorCare', fn (): Donation => $this->getRecord(), after: fn () => $this->recorded()),
            EditAction::make()->icon('heroicon-o-pencil-square'),
            Action::make('backToList')
                ->label('Back to List')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->url(DonationResource::getUrl('index')),
        ];
    }

    /** The history tab reloads, and the summary and timeline follow what was recorded. */
    public function recorded(): void
    {
        $this->getRecord()->refresh();
        $this->dispatch('donor-communication-recorded');
    }
}

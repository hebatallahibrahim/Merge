<?php

declare(strict_types=1);

namespace App\Filament\Resources\Donations\Schemas;

use App\Domain\Donation\Models\CommunicationStatus;
use App\Domain\Donation\Models\Donation;
use App\Filament\Resources\Donations\DonationResource;
use App\Filament\Resources\Donations\DonorCareActions;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/**
 * The gift and its donor, read only (Donor Care's Screen 02 and Finance's
 * donation review, 28 November 2026).
 */
class DonationInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'lg' => 2])->components([
            Section::make('Donor information')
                ->icon('heroicon-o-heart')
                ->columns(2)
                ->schema([
                    TextEntry::make('donor_name')->label('Donor name')->placeholder('—'),
                    TextEntry::make('donor_type')->label('Donor type')
                        ->formatStateUsing(fn (?string $state): string => DonorCareActions::donorTypes()[$state] ?? (string) $state)
                        ->placeholder('Not recorded'),
                    TextEntry::make('donor_email')->label('Email')->placeholder('Not recorded')->copyable(),
                    TextEntry::make('donor_phone')->label('Phone')->placeholder('Not recorded')->copyable(),
                    TextEntry::make('communication_status')->label('Communication status')
                        ->badge()
                        ->formatStateUsing(fn (?CommunicationStatus $state): string => $state?->label() ?? 'Not started')
                        ->color(fn (?CommunicationStatus $state): string => $state?->color() ?? 'gray')
                        ->placeholder('Not started'),
                    TextEntry::make('related_donations')->label('Other gifts from this donor')
                        ->state(fn (Donation $record): ?HtmlString => self::otherGifts($record))
                        ->placeholder('None found'),
                ]),

            Section::make('Gift')
                ->icon('heroicon-o-gift')
                ->columns(2)
                ->schema([
                    TextEntry::make('reference')->label('Donation ID')->weight('bold'),
                    TextEntry::make('received_at')->label('Received')->dateTime('d M Y'),
                    TextEntry::make('sponsorshipItem.external_name')->label('Item')->placeholder('—'),
                    TextEntry::make('quantity')->label('Quantity'),
                    TextEntry::make('amount')->money(fn (Donation $record): string => $record->currency ?: 'USD'),
                    IconEntry::make('is_recurring')->label('Recurring')->boolean(),
                    TextEntry::make('preferredCountry.name')->label('Preferred country')->placeholder('Not specified'),
                    TextEntry::make('preferred_region_note')->label('Region note')->placeholder('—'),
                    TextEntry::make('dedication')->placeholder('—')->columnSpanFull(),
                ]),
        ]);
    }

    /** Matched on the CRM contact, else the email, else the exact name. */
    private static function otherGifts(Donation $donation): ?HtmlString
    {
        $match = match (true) {
            $donation->virtuous_contact_id !== null => fn (Builder $q) => $q->where('virtuous_contact_id', $donation->virtuous_contact_id),
            filled($donation->donor_email) => fn (Builder $q) => $q->where('donor_email', $donation->donor_email),
            filled($donation->donor_name) => fn (Builder $q) => $q->where('donor_name', $donation->donor_name),
            default => null,
        };

        if ($match === null) {
            return null;
        }

        $others = Donation::query()->whereKeyNot($donation->getKey())->where($match)
            ->latest('received_at')->limit(10)->get(['id', 'reference']);

        if ($others->isEmpty()) {
            return null;
        }

        return new HtmlString($others->map(fn (Donation $d): string => sprintf(
            '<a href="%s" class="text-primary-600 underline">%s</a>',
            e(DonationResource::getUrl('view', ['record' => $d])),
            e($d->reference),
        ))->implode(', '));
    }
}

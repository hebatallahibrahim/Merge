<?php

declare(strict_types=1);

namespace App\Filament\Resources\Donations\Schemas;

use App\Domain\Donation\Models\Donation;
use App\Domain\Project\Models\Country;
use App\Domain\Sponsorship\Models\SponsorshipItem;
use App\Filament\Resources\Donations\DonorCareActions;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class DonationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Gift')
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    TextInput::make('reference')->required()->maxLength(255)
                        // A clash used to reach the database and end in an error page.
                        ->unique(table: Donation::class, column: 'reference', ignoreRecord: true),
                    TextInput::make('donor_name')->maxLength(255),

                    Select::make('sponsorship_item_id')
                        ->label('Donation form item')
                        ->options(fn (): array => SponsorshipItem::where('is_active', true)
                            ->orderBy('external_name')->pluck('external_name', 'id')->all())
                        ->searchable()
                        ->helperText('Decides whether projects are created, and of what type.'),

                    TextInput::make('quantity')
                        ->numeric()->default(1)->minValue(1)->required()
                        ->helperText('Each unit becomes its own project.'),

                    TextInput::make('amount')->numeric()->prefix('$')->required(),
                    TextInput::make('currency')->default('USD')->maxLength(3)->required(),

                    DateTimePicker::make('received_at')->default(now())->required(),
                    Toggle::make('is_recurring')->label('Recurring gift'),
                ]),

            // Gathered by Donor Care until the CRM supplies them (28 November 2026).
            Section::make('Donor contact')
                ->columnSpanFull()
                ->columns(3)
                ->schema([
                    TextInput::make('donor_email')->label('Email')->email()->maxLength(255),
                    TextInput::make('donor_phone')->label('Phone')->tel()->maxLength(255),
                    Select::make('donor_type')->label('Donor type')->options(DonorCareActions::donorTypes()),
                ]),

            Section::make('Destination preference')
                ->columnSpanFull()
                ->columns(2)
                ->description('What the donor asked for. The country actually used is held on each project.')
                ->schema([
                    Select::make('preferred_country_id')
                        ->label('Preferred country')
                        ->options(fn (): array => Country::orderBy('name')->pluck('name', 'id')->all())
                        ->searchable()
                        ->placeholder('Not specified'),
                    TextInput::make('preferred_region_note')->label('Region note')->maxLength(255),
                ]),

            Section::make('Dedication')
                ->columnSpanFull()
                ->schema([Textarea::make('dedication')->rows(2)]),

            Section::make('CRM references')
                ->columnSpanFull()
                ->columns(2)
                ->collapsed()
                ->schema([
                    TextInput::make('virtuous_gift_id')->label('Gift ID')->numeric()
                        ->unique(table: Donation::class, column: 'virtuous_gift_id', ignoreRecord: true),
                    TextInput::make('virtuous_contact_id')->label('Contact ID')->numeric(),
                ]),
        ]);
    }
}

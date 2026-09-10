<?php

declare(strict_types=1);

namespace App\Filament\Resources\SponsorshipItems\Schemas;

use App\Domain\Project\Models\WellType;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SponsorshipItemForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    TextInput::make('external_name')
                        ->label('Name on the donation form')
                        ->required()->maxLength(255)->columnSpanFull()
                        ->helperText('Must match the form exactly. This is the matching key when a gift arrives.'),

                    TextInput::make('external_reference')
                        ->label('CRM designation reference')
                        ->maxLength(255),

                    TextInput::make('donor_price')->label('Donor price')->numeric()->prefix('$'),

                    Select::make('well_type_id')
                        ->label('Project type')
                        ->options(fn (): array => WellType::orderBy('name')->pluck('name', 'id')->all())
                        ->placeholder('Not determined by the item')
                        ->helperText('Leave empty where the item names more than one possibility.'),

                    Toggle::make('creates_project')
                        ->label('Creates a delivery project')
                        ->default(true)
                        ->helperText('Off for truck refills and similar.'),

                    Select::make('countries')
                        ->relationship('countries', 'name')
                        ->multiple()->preload()->searchable()
                        ->columnSpanFull()
                        ->label('Countries covered'),

                    Toggle::make('is_active')->default(true),
                ]),
        ]);
    }
}

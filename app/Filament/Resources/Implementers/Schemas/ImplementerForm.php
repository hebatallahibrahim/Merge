<?php

declare(strict_types=1);

namespace App\Filament\Resources\Implementers\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ImplementerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    TextInput::make('code')
                        ->disabled()
                        ->dehydrated(false)
                        ->placeholder('Issued when saved, e.g. PRT-PAK-001')
                        ->helperText('Made from one of the partner\'s countries when first saved. It does not change afterwards.')
                        ->columnSpanFull(),

                    TextInput::make('name')
                        ->required()
                        ->maxLength(255)
                        ->columnSpanFull(),

                    // Partners work across borders, so this is a
                    // relationship rather than a single country.
                    Select::make('countries')
                        ->relationship('countries', 'name')
                        ->multiple()
                        ->preload()
                        ->searchable()
                        ->required()
                        ->columnSpanFull()
                        ->helperText('Every country this partner is registered to work in.'),

                    TextInput::make('contact_name')->maxLength(255),
                    TextInput::make('contact_email')->email()->maxLength(255),
                    TextInput::make('contact_phone')->tel()->maxLength(255),

                    Toggle::make('is_active')->default(true),
                ]),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources\WaitingList\Schemas;

use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\WellType;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class WaitingListEntryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    Select::make('country_id')
                        ->label('Country')
                        ->options(fn (): array => Country::where('is_active', true)
                            ->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable()->required(),

                    Select::make('well_type_id')
                        ->label('Project Type')
                        ->options(fn (): array => WellType::where('is_active', true)
                            ->orderBy('name')->pluck('name', 'id')->all())
                        ->placeholder('Any type'),

                    TextInput::make('priority')
                        ->numeric()->default(100)->required()
                        ->helperText('Lower numbers are taken first.'),

                    TextInput::make('urgency')
                        ->numeric()->minValue(1)->maxValue(10)
                        ->helperText('Breaks ties between equal priorities.'),

                    Toggle::make('is_ready')
                        ->label('Site Ready')
                        ->helperText('Assessment done and a location identified.'),

                    Toggle::make('has_approved_implementer')
                        ->label('Partner in Place')
                        ->helperText('An approved partner is available for this country.'),

                    Toggle::make('is_active')->default(true),
                ]),

            Textarea::make('note')->columnSpanFull()->rows(2),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources\StageDeliverables\Schemas;

use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\StageDeliverableDefinition;
use App\Domain\Engineering\Support\FieldFormCatalogue;
use App\Domain\Project\Models\WellType;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class StageDeliverableDefinitionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    Select::make('stage')
                        ->label('Engineering Stage')
                        ->options(fn (): array => collect(EngineeringStage::cases())
                            ->mapWithKeys(fn (EngineeringStage $s) => [$s->value => $s->label()])->all())
                        ->required()->searchable(),

                    Select::make('well_type_id')
                        ->label('Project Type')
                        ->options(fn (): array => WellType::orderBy('name')->pluck('name', 'id')->all())
                        ->placeholder('All types')
                        ->helperText('Leave empty where the requirement is the same for every type.'),

                    TextInput::make('name')->required()->maxLength(255),

                    Select::make('type')
                        ->options(StageDeliverableDefinition::TYPES)
                        ->required()
                        ->helperText('Link items take links only; text items are written in.'),

                    Select::make('form_code')
                        ->label('Filled in on Screen As')
                        ->options(fn (): array => FieldFormCatalogue::options())
                        ->placeholder('Not a field form')
                        ->searchable()
                        ->helperText('Handing this field form in on screen then counts as this item. A file or link is still accepted.'),

                    TextInput::make('minimum_count')
                        ->label('Minimum Required')
                        ->numeric()->default(1)->minValue(1)->required(),

                    Toggle::make('is_required')
                        ->default(true)
                        ->helperText('Required items block stage approval until submitted and accepted.'),

                    Toggle::make('is_provisional')
                        ->label('Provisional')
                        ->helperText('Turn off once Engineering has confirmed this requirement.'),

                    Textarea::make('description')->columnSpanFull()->rows(2),
                ]),
        ]);
    }
}

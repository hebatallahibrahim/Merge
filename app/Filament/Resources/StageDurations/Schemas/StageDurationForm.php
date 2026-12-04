<?php

declare(strict_types=1);

namespace App\Filament\Resources\StageDurations\Schemas;

use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\WellType;
use App\Domain\Project\States\ProjectState;
use App\Domain\Report\Support\WellReport;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class StageDurationForm
{
    /** @return array<string, string> the stages a well can be at and still be timed */
    public static function stages(): array
    {
        $stages = ProjectState::all()
            ->reject(fn (string $class): bool => (new $class(null))->isTerminal())
            ->mapWithKeys(fn (string $class, string $name): array => [$name => (new $class(null))->label()])
            ->all();

        // In the order a well goes through them, not the order they are declared.
        return array_replace(array_intersect_key(WellReport::stages(), $stages), $stages);
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('stage')
                ->options(self::stages())
                ->required()
                // One duration per stage, country and type.
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, callable $get) => $rule
                    ->where('country_id', $get('country_id'))
                    ->where('well_type_id', $get('well_type_id')))
                ->validationMessages(['unique' => 'There is already a duration for this stage, country and type.']),

            TextInput::make('days')
                ->label('Days')
                ->numeric()
                ->integer()
                ->minValue(1)
                ->maxValue(3650)
                ->required(),

            Select::make('country_id')
                ->label('Country')
                ->options(fn (): array => Country::orderBy('name')->pluck('name', 'id')->all())
                ->placeholder('All countries')
                ->searchable(),

            Select::make('well_type_id')
                ->label('Well Type')
                ->options(fn (): array => WellType::orderBy('name')->pluck('name', 'id')->all())
                ->placeholder('All types'),
        ])->columns(2);
    }
}

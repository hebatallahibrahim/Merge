<?php

declare(strict_types=1);

namespace App\Filament\Resources\Implementers\RelationManagers;

use App\Domain\Project\Models\Region;
use App\Domain\Project\Models\WellType;
use Carbon\Carbon;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Agreed rates, one row per signed arrangement.
 *
 * Dates rather than a year, because agreements follow contract terms —
 * the Pakistan MoU runs 6 Jan to 31 Dec 2026. Storing the term means
 * renegotiating never changes what an existing project already cost.
 */
class PricesRelationManager extends RelationManager
{
    protected static string $relationship = 'prices';

    protected static ?string $title = 'Agreed rates';

    protected static ?string $modelLabel = 'agreed rate';

    private static function managesRates(): bool
    {
        return auth()->user()?->role?->managesRates() ?? false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            // Only countries this partner actually works in.
            Select::make('country_id')
                ->label('Country')
                ->options(fn (): array => $this->getOwnerRecord()
                    ->countries()->orderBy('name')->pluck('name', 'countries.id')->all())
                ->live()
                ->required(),

            Select::make('region_id')
                ->label('Region')
                ->options(fn (callable $get): array => $get('country_id')
                    ? Region::where('country_id', $get('country_id'))
                        ->orderBy('name')->pluck('name', 'id')->all()
                    : [])
                ->placeholder('Whole country')
                ->helperText('Leave empty unless the rate differs by province.'),

            Select::make('well_type_id')
                ->label('Well type')
                ->options(fn (): array => WellType::where('is_active', true)
                    ->orderBy('name')->pluck('name', 'id')->all())
                ->required(),

            TextInput::make('price')->numeric()->prefix('$')->required(),
            TextInput::make('currency')->default('USD')->maxLength(3)->required(),

            DatePicker::make('valid_from')->required(),
            DatePicker::make('valid_to')->required()->after('valid_from'),

            TextInput::make('agreement_reference')
                ->label('Agreement')
                ->placeholder('e.g. MoU HIN-PAK Water Access 2026')
                ->maxLength(255)
                ->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('country.name')->label('Country')->sortable(),
                TextColumn::make('region.name')->label('Region')->placeholder('Whole country'),
                TextColumn::make('wellType.name')->label('Well type')->sortable(),

                TextColumn::make('price')
                    ->money('USD')
                    ->sortable(),

                TextColumn::make('valid_from')->date('d M Y')->label('From'),
                TextColumn::make('valid_to')
                    ->date('d M Y')
                    ->label('To')
                    // Expired agreements stop being usable silently, so
                    // flag them where they are managed.
                    ->color(fn ($state): string => $state && Carbon::parse($state)->isPast() ? 'danger' : 'gray'),

                TextColumn::make('agreement_reference')->label('Agreement')->placeholder('—')->toggleable(),
            ])
            // Rates fix what every new contract costs, so only rate managers
            // change them. The policy says the same; this keeps the buttons
            // honest even on pages that skip policy checks.
            ->headerActions([CreateAction::make()->visible(fn (): bool => self::managesRates())])
            ->recordActions([
                EditAction::make()->visible(fn (): bool => self::managesRates()),
                DeleteAction::make()->visible(fn (): bool => self::managesRates()),
            ])
            ->defaultSort('valid_to', 'desc');
    }
}

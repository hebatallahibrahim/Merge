<?php

declare(strict_types=1);

namespace App\Filament\Resources\Implementers\RelationManagers;

use App\Domain\Implementer\Models\ImplementerAgreement;
use App\Domain\Project\Models\Region;
use App\Domain\Project\Models\WellType;
use App\Models\User;
use Carbon\Carbon;
use Filament\Actions\Action;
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
use Illuminate\Support\HtmlString;

/**
 * Agreed rates, each under one of the partner's agreements.
 *
 * Dates rather than a year, because agreements follow contract terms —
 * the Pakistan MoU runs 6 Jan to 31 Dec 2026. The rate takes the
 * agreement's term, and a project copies its price when contracted, so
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

            // The rate runs for the agreement's term, so the dates come from
            // there and are not typed twice.
            Select::make('agreement_id')
                ->label('Agreement')
                ->options(fn (): array => $this->getOwnerRecord()->agreements()
                    ->orderByDesc('valid_to')->get()
                    ->mapWithKeys(fn (ImplementerAgreement $a): array => [
                        $a->getKey() => "{$a->displayName()} ({$a->valid_from->format('d M Y')} – {$a->valid_to->format('d M Y')})",
                    ])->all())
                ->required()
                ->createOptionForm([
                    TextInput::make('title')->label('Agreement')->placeholder('e.g. MoU HIN-PAK Water Access 2026')->maxLength(255),
                    DatePicker::make('valid_from')->label('Starts')->required(),
                    DatePicker::make('valid_to')->label('Ends')->required()->after('valid_from'),
                ])
                ->createOptionUsing(fn (array $data): int => $this->getOwnerRecord()->agreements()->create($data)->getKey())
                ->helperText('The rate runs from the agreement\'s start to its end.')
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

                TextColumn::make('agreement.code')->label('Agreement')->placeholder('—')
                    ->tooltip(fn ($record): ?string => $record->agreement?->title),
            ])
            // Rates fix what every new contract costs, so only rate managers
            // change them. The policy says the same; this keeps the buttons
            // honest even on pages that skip policy checks.
            ->headerActions([CreateAction::make()->visible(fn (): bool => self::managesRates())])
            ->recordActions([
                Action::make('history')
                    ->label('History')
                    ->icon('heroicon-o-clock')
                    ->color('gray')
                    ->visible(fn ($record): bool => $record->history()->isNotEmpty())
                    ->modalHeading('Earlier values of this rate')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->modalContent(fn ($record) => new HtmlString(
                        '<ul style="line-height:1.8">'.$record->history()->map(fn ($row): string => '<li>'
                            .e(\Illuminate\Support\Carbon::parse($row->created_at)->format('d M Y')).': '
                            .e($row->previous_price ?? '—').' → '.e($row->new_price).' '.e($row->currency)
                            .($row->changed_by ? ' ('.e(User::find($row->changed_by)?->name).')' : '').'</li>')->implode('').'</ul>',
                    )),
                EditAction::make()->visible(fn (): bool => self::managesRates()),
                // A rate that has been changed keeps its history, so it is not
                // deleted (the history would go with it). Let its agreement lapse.
                DeleteAction::make()->visible(fn ($record): bool => self::managesRates() && $record->history()->isEmpty()),
            ])
            ->defaultSort('valid_to', 'desc');
    }
}

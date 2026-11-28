<?php

declare(strict_types=1);

namespace App\Filament\Resources\Implementers\RelationManagers;

use App\Domain\Implementer\Models\ImplementerAgreement;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Signed agreements with this partner, each with its own code and term.
 *
 * The rates under an agreement run for exactly its term, so renewing
 * means moving the end date here (or adding the new year's agreement),
 * and the team is warned two months before one runs out.
 */
class AgreementsRelationManager extends RelationManager
{
    protected static string $relationship = 'agreements';

    protected static ?string $title = 'Agreements';

    protected static ?string $modelLabel = 'agreement';

    private static function managesRates(): bool
    {
        return auth()->user()?->role?->managesRates() ?? false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')
                ->disabled()
                ->dehydrated(false)
                ->placeholder('Issued when saved, e.g. AGR-PAK-001-2026-01'),

            TextInput::make('title')
                ->label('Agreement')
                ->placeholder('e.g. MoU HIN-PAK Water Access 2026')
                ->maxLength(255),

            DatePicker::make('valid_from')->label('Starts')->required(),
            DatePicker::make('valid_to')->label('Ends')->required()->after('valid_from'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            // Filament's default reads "Create a agreement".
            ->emptyStateDescription('Create an agreement to get started.')
            ->columns([
                TextColumn::make('code')->searchable()->weight('bold')->copyable(),
                TextColumn::make('title')->label('Agreement')->placeholder('—')->wrap(),
                TextColumn::make('valid_from')->label('Starts')->date('d M Y'),
                TextColumn::make('valid_to')->label('Ends')->date('d M Y')->sortable(),

                TextColumn::make('state')
                    ->label('Status')
                    ->badge()
                    ->state(fn (ImplementerAgreement $record): string => match (true) {
                        $record->isExpired() => 'Expired',
                        $record->isDueForRenewal() => 'Renew soon',
                        default => 'Active',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'Expired' => 'danger',
                        'Renew soon' => 'warning',
                        default => 'success',
                    }),

                TextColumn::make('prices_count')->counts('prices')->label('Rates'),
            ])
            // The policy says the same; this keeps the buttons honest on
            // pages that skip policy checks.
            ->headerActions([CreateAction::make()->visible(fn (): bool => self::managesRates())])
            ->recordActions([
                EditAction::make()->visible(fn (): bool => self::managesRates()),
                // Deleting an agreement would leave its rates without one.
                DeleteAction::make()->visible(fn (ImplementerAgreement $record): bool => self::managesRates()
                    && ! $record->prices()->exists()),
            ])
            ->defaultSort('valid_to', 'desc');
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources\Implementers\RelationManagers;

use App\Domain\Implementer\Models\ImplementerAgreement;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Signed agreements with this partner, each with its own code and term.
 * Called annual agreements, beside the agreement each well has (client,
 * 3 December 2026: keep the one per project and have an annual one too).
 *
 * The rates under an agreement run for exactly its term, so renewing
 * means moving the end date here (or adding the new year's agreement),
 * and the team is warned two months before one runs out.
 */
class AgreementsRelationManager extends RelationManager
{
    protected static string $relationship = 'agreements';

    protected static ?string $title = 'Annual agreements';

    protected static ?string $modelLabel = 'annual agreement';

    /** The signed copy: a PDF or a scan, nothing a browser would run. */
    public const SIGNED_COPY_TYPES = ['application/pdf', 'image/jpeg', 'image/png'];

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

            FileUpload::make('signed_file_path')
                ->label('Signed copy')
                ->helperText('The signed agreement, as a PDF or a scan.')
                // Private: opened only through the signed-in route.
                ->disk('local')
                ->directory('partner-agreements')
                ->acceptedFileTypes(self::SIGNED_COPY_TYPES)
                ->rule('extensions:pdf,jpg,jpeg,png')
                ->maxSize(20480)
                ->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            // Filament's default reads "Create a agreement".
            ->emptyStateDescription('Create an annual agreement to get started.')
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

                IconColumn::make('signed_copy')
                    ->label('Signed copy')
                    ->state(fn (ImplementerAgreement $record): bool => $record->hasSignedCopy())
                    ->boolean(),
            ])
            // The policy says the same; this keeps the buttons honest on
            // pages that skip policy checks.
            ->headerActions([CreateAction::make()->visible(fn (): bool => self::managesRates())])
            ->recordActions([
                Action::make('print')
                    ->label('Print')
                    ->icon('heroicon-o-printer')
                    ->url(fn (ImplementerAgreement $record): string => route('partner-agreements.print', $record), shouldOpenInNewTab: true),
                Action::make('signedCopy')
                    ->label('Signed copy')
                    ->icon('heroicon-o-paper-clip')
                    ->visible(fn (ImplementerAgreement $record): bool => $record->hasSignedCopy())
                    ->url(fn (ImplementerAgreement $record): string => route('partner-agreements.file', $record), shouldOpenInNewTab: true),
                EditAction::make()->visible(fn (): bool => self::managesRates()),
                // Deleting an agreement would leave its rates without one.
                DeleteAction::make()->visible(fn (ImplementerAgreement $record): bool => self::managesRates()
                    && ! $record->prices()->exists()),
            ])
            ->defaultSort('valid_to', 'desc');
    }
}

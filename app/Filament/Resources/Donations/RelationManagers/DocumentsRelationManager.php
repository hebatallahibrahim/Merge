<?php

declare(strict_types=1);

namespace App\Filament\Resources\Donations\RelationManagers;

use App\Domain\Document\Models\ProjectDocument;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * The photos and documents filed on this gift's wells, in one place for
 * Donor Care (the client's Donor Care design, Screen 02, "Documents"), who
 * sends them with the completion email. Read only: documents are filed on
 * the project.
 */
class DocumentsRelationManager extends RelationManager
{
    protected static string $relationship = 'documents';

    protected static ?string $title = 'Documents';

    protected static string|BackedEnum|null $icon = 'heroicon-o-document-text';

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) $ownerRecord->documents()->count();
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('title')
            // Through the projects table, so the column is named in full.
            ->modifyQueryUsing(fn ($query) => $query->with('project')->latest('project_documents.created_at'))
            ->columns([
                TextColumn::make('title')->searchable()->wrap(),
                TextColumn::make('project.project_id')->label('Project'),
                TextColumn::make('type')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $state ? str($state)->headline()->toString() : '—'),
                TextColumn::make('document_date')->label('Dated')->date('d M Y')->placeholder('—'),
            ])
            ->recordActions([
                Action::make('open')
                    ->label('Open')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (?ProjectDocument $record): ?string => $record?->openUrl())
                    ->openUrlInNewTab(),
            ])
            ->emptyStateHeading('No Documents Yet')
            ->emptyStateDescription('Photos and documents filed on the wells appear here.');
    }
}

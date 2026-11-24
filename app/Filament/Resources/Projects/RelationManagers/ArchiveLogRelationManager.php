<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Domain\Project\Models\ProjectArchiveEvent;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Who archived or reopened the well, when and why.
 *
 * The client asks for reopening to be logged; this is where the log is
 * read. Nothing here can be added to or changed by hand.
 */
class ArchiveLogRelationManager extends RelationManager
{
    protected static string $relationship = 'archiveEvents';

    protected static ?string $title = 'Archive log';

    /** Shown once there is something to show, to the charity's own staff. */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return $user !== null
            && ! $user->isPartner()
            && $user->can('view', $ownerRecord)
            && $ownerRecord->archiveEvents()->exists();
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('d M Y H:i'),

                TextColumn::make('action')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $state === ProjectArchiveEvent::REOPENED ? 'Reopened' : 'Archived')
                    ->color(fn (?string $state): string => $state === ProjectArchiveEvent::REOPENED ? 'warning' : 'gray'),

                TextColumn::make('user.name')->label('By')->placeholder('—'),

                // The reason for a reopening, or the exception an archive was
                // made under, with what was missing at the time.
                TextColumn::make('note')
                    ->label('Reason or exception')
                    ->placeholder('—')
                    ->description(fn (ProjectArchiveEvent $record): ?string => ($gaps = $record->checklist['gaps'] ?? []) === []
                        ? null
                        : 'Missing at the time: '.implode('; ', $gaps))
                    ->wrap(),
            ])
            ->paginated(false);
    }
}

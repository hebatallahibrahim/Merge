<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Domain\Project\States\ProjectState;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Every stage change on the well, who made it and when: the audit trail
 * ProjectTransitioner has always written, now shown (the client's master
 * record asks for "last update" and the history of changes to be
 * visible). Read only.
 */
class StageHistoryRelationManager extends RelationManager
{
    protected static string $relationship = 'statusHistory';

    protected static ?string $title = 'Stage history';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return $user !== null && ! $user->isPartner() && $user->can('view', $ownerRecord);
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    private function label(?string $state): string
    {
        if ($state === null) {
            return '—';
        }

        return ProjectState::resolveStateClass($state)
            ? ProjectState::make($state, $this->getOwnerRecord())->label()
            : str($state)->headline()->toString();
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('changedBy'))
            ->columns([
                TextColumn::make('changed_at')->label('When')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('from_status')->label('From')->formatStateUsing(fn (?string $state): string => $this->label($state))->placeholder('—'),
                TextColumn::make('to_status')->label('To')->badge()->formatStateUsing(fn (?string $state): string => $this->label($state)),
                TextColumn::make('changedBy.name')->label('By')->placeholder('System'),
                TextColumn::make('note')->wrap()->limit(80)->placeholder('—'),
            ])
            ->defaultSort('changed_at', 'desc')
            ->paginated([10, 25, 50]);
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources\Donations\RelationManagers;

use App\Domain\Project\Models\Project;
use App\Domain\Project\States\ProjectState;
use App\Domain\Project\Support\WorkStatus;
use App\Filament\Resources\Projects\ProjectResource;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * The wells this gift paid for, so Donor Care sees where each stands
 * before writing to the donor (client document, 28 November 2026).
 * Read only: wells are changed on their own page.
 */
class ProjectsRelationManager extends RelationManager
{
    protected static string $relationship = 'projects';

    protected static ?string $title = 'Related projects';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['wellType', 'country']))
            ->columns([
                TextColumn::make('project_id')->label('Project code')->weight('bold')->searchable(),
                TextColumn::make('wellType.name')->label('Well type')->placeholder('—'),
                TextColumn::make('country.name')->label('Country')->placeholder('Not assigned yet'),
                TextColumn::make('status')
                    ->label('Current stage')
                    ->badge()
                    ->formatStateUsing(fn (?ProjectState $state): string => $state?->label() ?? '—')
                    ->color(fn (?ProjectState $state): string => $state?->color() ?? 'gray'),
                TextColumn::make('work_status')
                    ->label('Project status')
                    ->state(fn (Project $record): string => WorkStatus::of($record)->label())
                    ->badge()
                    ->color(fn (Project $record): string => WorkStatus::of($record)->color()),
            ])
            ->recordActions([
                Action::make('viewProject')
                    ->label('View project')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (Project $record): string => ProjectResource::getUrl('view', ['record' => $record])),
            ])
            ->defaultSort('id')
            ->paginated(false);
    }
}

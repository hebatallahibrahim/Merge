<?php

declare(strict_types=1);

namespace App\Filament\Resources\Implementers\RelationManagers;

use App\Domain\Project\Models\Project;
use App\Domain\Project\States\ProjectState;
use App\Domain\Project\Support\WorkStatus;
use App\Domain\Report\Support\WellReport;
use App\Filament\Resources\Projects\ProjectResource;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The wells assigned to this partner (the client's Operations workflow,
 * Screen 03): searched by code, filtered by stage or status, each opening
 * the project. Read only: a well is assigned and moved from the project.
 */
class ProjectsRelationManager extends RelationManager
{
    protected static string $relationship = 'projects';

    protected static ?string $title = 'Assigned projects';

    protected static ?string $modelLabel = 'project';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('project_id')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['wellType', 'country', 'region'])->withWorkFacts())
            ->columns([
                TextColumn::make('project_id')->label('Project')->searchable()->sortable()->weight('bold'),
                TextColumn::make('wellType.name')->label('Type')->placeholder('—'),
                TextColumn::make('location')
                    ->label('Location')
                    ->state(fn (Project $record): string => collect([$record->village, $record->region?->name, $record->country?->name])->filter()->implode(', ') ?: '—'),
                TextColumn::make('status')
                    ->label('Stage')
                    ->badge()
                    ->formatStateUsing(fn (?ProjectState $state): string => $state?->label() ?? '—')
                    ->color(fn (?ProjectState $state): string => $state?->color() ?? 'gray'),
                TextColumn::make('work_status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (Project $record): WorkStatus => WorkStatus::of($record))
                    ->formatStateUsing(fn (WorkStatus $state): string => $state->label())
                    ->color(fn (WorkStatus $state): string => $state->color()),
            ])
            ->filters([
                SelectFilter::make('status')->label('Stage')->multiple()->options(fn (): array => WellReport::stages()),
                SelectFilter::make('work_status')
                    ->label('Status')
                    ->multiple()
                    ->options(collect(WorkStatus::cases())->mapWithKeys(fn (WorkStatus $s): array => [$s->value => $s->label()])->all())
                    ->query(fn (Builder $query, array $data): Builder => blank($data['values'] ?? null)
                        ? $query
                        : $query->where(function (Builder $any) use ($data): void {
                            foreach ($data['values'] as $value) {
                                $any->orWhere(fn (Builder $one) => WorkStatus::constrain($one, WorkStatus::from($value)));
                            }
                        })),
            ])
            ->recordUrl(fn (Project $record): string => ProjectResource::getUrl('view', ['record' => $record]))
            ->recordActions([
                Action::make('open')
                    ->label('Open')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (Project $record): string => ProjectResource::getUrl('view', ['record' => $record])),
            ])
            ->defaultSort('project_id', 'desc')
            ->emptyStateHeading('No projects assigned yet');
    }
}

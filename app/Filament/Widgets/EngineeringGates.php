<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Report\Support\DashboardFilters;
use App\Filament\Resources\Projects\ProjectResource;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Approval gates waiting on someone.
 *
 * These are what hold projects up, so they belong on the dashboard
 * rather than buried inside each project.
 */
class EngineeringGates extends TableWidget
{
    use InteractsWithPageFilters;

    protected static ?string $heading = 'Engineering Approvals Outstanding';

    // Lower left of Welcome (client, 28 Nov 2026).
    protected int|string|array $columnSpan = 1;

    protected static ?int $sort = 3;

    /** Figures across every well, which are not a partner's to see. */
    public static function canView(): bool
    {
        return ! (auth()->user()?->isPartner() ?? false);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => ProjectEngineeringStage::query()
                ->where('is_approval_gate', true)
                ->whereIn('status', [
                    ProjectEngineeringStage::SUBMITTED,
                    ProjectEngineeringStage::IN_PROGRESS,
                ])
                // The Welcome filters narrow the gates to the wells they pick.
                ->whereHas('project', fn (Builder $q) => DashboardFilters::apply($q, $this->pageFilters))
                ->with(['project.country']))
            ->columns([
                TextColumn::make('project.project_id')->label('Project')->searchable(),
                TextColumn::make('project.country.name')->label('Country')->placeholder('—'),
                TextColumn::make('stage')
                    ->label('Gate')
                    ->formatStateUsing(fn ($state): string => $state->label())
                    ->wrap(),
                // Worded as in the Engineering tab ("In Progress", not "in_progress").
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $state ? str($state)->headline()->toString() : '—')
                    ->color(fn (?string $state): string => $state === ProjectEngineeringStage::SUBMITTED ? 'info' : 'warning'),
                TextColumn::make('started_at')->label('Since')->date('d M Y')->placeholder('—'),
            ])
            ->recordActions([
                Action::make('open')
                    ->label('Open Project')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (?ProjectEngineeringStage $record): string => ProjectResource::getUrl('view', [
                        'record' => $record?->project_id,
                    ])),
            ])
            ->emptyStateHeading('Nothing Awaiting Approval')
            ->paginated([5, 10]);
    }
}

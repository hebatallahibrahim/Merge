<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Domain\Lifecycle\Actions\TickLifecycleStep;
use App\Domain\Lifecycle\Models\ProjectLifecycleStep;
use App\Domain\Lifecycle\Support\LifecyclePhase;
use App\Domain\Lifecycle\Support\StepStatus;
use App\Domain\Lifecycle\Support\WaterWellSteps;
use App\Domain\Project\Models\Project;
use App\Filament\Support\DomainStep;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\On;

/**
 * Progress Tracking: the well's place in the Unified Program Lifecycle
 * (the client's requirement of 1 December 2026), as a checklist of
 * Main Phase → Sub-Phase → Step with each step's status, when it started
 * and finished, and who finished it.
 *
 * Most steps move by themselves from what is recorded; a manual step is
 * ticked here by the role responsible. The history of every change is
 * one click away.
 */
class LifecycleRelationManager extends RelationManager
{
    protected static string $relationship = 'lifecycleSteps';

    protected static ?string $title = 'Progress Tracking';

    protected static string|BackedEnum|null $icon = 'heroicon-o-map';

    public function isReadOnly(): bool
    {
        // Each action checks the role itself.
        return false;
    }

    #[On('project-updated')]
    public function refreshLifecycle(): void
    {
        $this->resetTable();
    }

    private function project(): Project
    {
        /** @var Project */
        return $this->getOwnerRecord();
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitle(fn (ProjectLifecycleStep $record): string => $record->definition()?->label ?? $record->step)
            ->description(fn (): Htmlable => $this->position())
            ->modifyQueryUsing(fn ($query) => $query->with(['completedBy', 'tickedBy']))
            ->defaultGroup(Group::make('phase')
                ->getTitleFromRecordUsing(fn (ProjectLifecycleStep $r): string => $r->phase->label())
                ->orderQueryUsing(fn (Builder $query) => $query->orderBy('sequence'))
                ->collapsible())
            ->defaultSort('sequence')
            ->paginated(false)
            ->columns([
                TextColumn::make('step')
                    ->label('Step')
                    ->formatStateUsing(fn (ProjectLifecycleStep $r): string => $r->definition()?->label ?? $r->step)
                    ->weight('medium')
                    ->description(fn (ProjectLifecycleStep $r): string => $r->sub_phase->number().'. '.$r->sub_phase->label()
                        .($r->definition()?->tracking ? ' · followed, does not hold the well' : ''))
                    ->wrap(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (StepStatus $state): string => $state->label())
                    ->color(fn (StepStatus $state): string => $state->color())
                    ->icon(fn (StepStatus $state): string => $state->icon())
                    ->description(fn (ProjectLifecycleStep $r): ?string => $r->note),
                TextColumn::make('trigger')
                    ->label('Completes when')
                    ->state(fn (ProjectLifecycleStep $r): ?string => $r->definition()?->trigger)
                    ->wrap()
                    ->color('gray')
                    ->toggleable(),
                TextColumn::make('started_at')->label('Started')->date('d M Y')->placeholder('—'),
                TextColumn::make('completed_at')
                    ->label('Completed')
                    ->date('d M Y')
                    ->placeholder('—')
                    ->description(fn (ProjectLifecycleStep $r): ?string => $r->status === StepStatus::Completed
                        ? 'by '.($r->tickedBy?->name ?? $r->completedBy?->name ?? 'the system')
                        : null),
                TextColumn::make('days_at_step')
                    ->label('Days')
                    ->state(fn (ProjectLifecycleStep $r): ?int => $r->days())
                    ->placeholder('—')
                    ->alignEnd(),
            ])
            ->headerActions([
                Action::make('history')
                    ->label('History')
                    ->icon('heroicon-o-clock')
                    ->color('gray')
                    ->modalHeading('Lifecycle history')
                    ->modalDescription('Every change of a step\'s status and of the well\'s position, newest first.')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->modalContent(fn () => view('filament.projects.lifecycle-history', [
                        'events' => $this->project()->lifecycleEvents()->with('user')->limit(300)->get(),
                    ])),
            ])
            ->recordActions([
                Action::make('tick')
                    ->label('Mark completed')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->visible(fn (ProjectLifecycleStep $r): bool => $r->definition()?->mayTick(auth()->user()?->role) === true
                        && $r->ticked_at === null && ! $this->project()->isArchived())
                    ->requiresConfirmation()
                    ->modalHeading(fn (ProjectLifecycleStep $r): string => 'Mark "'.($r->definition()?->label ?? $r->step).'" completed?')
                    ->modalDescription('You will be recorded as the person who completed it, with today\'s date.')
                    ->action(fn (ProjectLifecycleStep $r) => $this->tick($r, true)),
                Action::make('untick')
                    ->label('Undo')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('gray')
                    ->visible(fn (ProjectLifecycleStep $r): bool => $r->definition()?->mayTick(auth()->user()?->role) === true
                        && $r->ticked_at !== null && ! $this->project()->isArchived())
                    ->requiresConfirmation()
                    ->modalDescription('The step goes back to not done; the history keeps both changes.')
                    ->action(fn (ProjectLifecycleStep $r) => $this->tick($r, false)),
            ])
            ->emptyStateHeading('Not tracked yet')
            ->emptyStateDescription('The lifecycle appears as soon as anything is recorded on the well.');
    }

    private function tick(ProjectLifecycleStep $record, bool $done): void
    {
        if (DomainStep::attempt(fn () => app(TickLifecycleStep::class)->handle($this->project(), $record->step, auth()->user(), $done))) {
            Notification::make()->success()->title($done ? 'Step completed' : 'Step reopened')->send();
            $this->dispatch('project-updated');
        }
    }

    /** "Ongoing › Implementation / Delivery › Drilling Execution · In Progress · 12 days" above the checklist. */
    private function position(): Htmlable
    {
        $p = Project::query()->find($this->project()->getKey()) ?? $this->project();
        $step = WaterWellSteps::find($p->lifecycle_step);

        if ($step === null) {
            return new HtmlString('');
        }

        $status = StepStatus::tryFrom((string) $p->lifecycle_step_status);
        $days = $p->lifecycle_since !== null ? (int) $p->lifecycle_since->diffInDays(now()) : null;

        return new HtmlString('<strong>Now at:</strong> '.e($step->phase()->label()).' › '.e($step->subPhase->label()).' › <strong>'.e($step->label).'</strong>'
            .($status ? ' · '.e($status->label()) : '')
            .($days !== null ? ' · '.$days.' day'.($days === 1 ? '' : 's').' here' : ''));
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        /** @var Project $ownerRecord */
        return LifecyclePhase::tryFrom((string) $ownerRecord->lifecycle_phase)?->label();
    }

    public static function getBadgeColor(Model $ownerRecord, string $pageClass): ?string
    {
        /** @var Project $ownerRecord */
        return LifecyclePhase::tryFrom((string) $ownerRecord->lifecycle_phase)?->color();
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Domain\Project\Actions\EscalateProjectIssue;
use App\Domain\Project\Actions\LiftProjectHold;
use App\Domain\Project\Actions\RaiseProjectIssue;
use App\Domain\Project\Actions\ResolveProjectIssue;
use App\Domain\Project\Actions\VerifyProjectIssue;
use App\Domain\Project\Actions\WorkProjectIssue;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\ProjectIssue;
use App\Domain\Project\States\ProjectState;
use App\Domain\Project\Support\IssueRegister;
use App\Filament\Support\DomainStep;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * The well's issues and blockers register (the client's workbook of 19
 * November 2026). One place for every hold, in every phase, with its
 * owner, plan, escalation and verified resolution.
 *
 * Internal to the charity: a partner's delays are recorded here, but the
 * partner does not see the register.
 */
class IssuesRelationManager extends RelationManager
{
    protected static string $relationship = 'issues';

    protected static ?string $title = 'Issues';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return $user !== null && ! $user->isPartner() && $user->can('view', $ownerRecord);
    }

    /** Each action carries its own check, as on the other tabs. */
    public function isReadOnly(): bool
    {
        return false;
    }

    private function project(): Project
    {
        return $this->getOwnerRecord();
    }

    private function canWork(): bool
    {
        return IssueRegister::mayWork(auth()->user()) && ! $this->project()->isArchived();
    }

    /** @return array<int, string> the charity's working staff, for owners and escalations */
    private static function staff(): array
    {
        return User::query()->orderBy('name')->get()
            ->filter(fn (User $u): bool => $u->role !== null && ! $u->role->isReadOnly())
            ->mapWithKeys(fn (User $u): array => [$u->getKey() => "{$u->name} ({$u->role->label()})"])
            ->all();
    }

    private function done(string $title): void
    {
        $this->dispatch('project-updated');
        Notification::make()->success()->title($title)->send();
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['owner', 'escalatedTo', 'verifiedBy']))
            ->description(fn (): string => ($holds = IssueRegister::holds($this->project()))->isEmpty()
                ? 'Issues and blockers on this well. A blocker puts the well On Hold until it is verified as fixed.'
                : 'On Hold: the stage cannot move while '.IssueRegister::references($holds).' '.($holds->count() === 1 ? 'is' : 'are').' open.')
            ->emptyStateHeading('No Issues')
            ->columns([
                TextColumn::make('reference')
                    ->label('Issue')
                    ->weight('medium')
                    ->description(fn (ProjectIssue $record): string => ProjectIssue::CATEGORIES[$record->category] ?? $record->category),

                TextColumn::make('description')->wrap()->limit(120),

                IconColumn::make('holding')
                    ->label('Holds')
                    ->state(fn (ProjectIssue $record): bool => $record->isHolding())
                    ->boolean()
                    ->trueIcon('heroicon-o-pause-circle')
                    ->trueColor('danger')
                    ->falseIcon('heroicon-o-minus')
                    ->falseColor('gray'),

                TextColumn::make('priority')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => ProjectIssue::PRIORITIES[$state] ?? '—')
                    ->color(fn (?string $state): string => match ($state) {
                        'critical' => 'danger',
                        'high' => 'warning',
                        'medium' => 'info',
                        default => 'gray',
                    }),

                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (ProjectIssue $record): string => $record->statusLabel())
                    ->color(fn (?string $state): string => match ($state) {
                        ProjectIssue::CLOSED => 'success',
                        ProjectIssue::RESOLVED => 'info',
                        ProjectIssue::WAITING => 'warning',
                        default => 'gray',
                    }),

                TextColumn::make('owner.name')
                    ->label('Owner')
                    ->placeholder('Nobody yet')
                    ->description(fn (ProjectIssue $record): ?string => $record->target_date
                        ? ($record->isOverdue() ? 'Overdue since ' : 'Due ').$record->target_date->format('d M Y')
                        : null),

                TextColumn::make('escalation_level')
                    ->label('Escalated')
                    ->formatStateUsing(fn (ProjectIssue $record): string => $record->escalation_level === 0
                        ? '—' : "Level {$record->escalation_level}")
                    ->description(fn (ProjectIssue $record): ?string => $record->escalatedTo?->name),

                TextColumn::make('phase')
                    ->label('Raised At')
                    ->formatStateUsing(fn (?string $state): string => $state && ProjectState::resolveStateClass($state)
                        ? ProjectState::make($state, $this->project())->label()
                        : ($state ?? '—'))
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options([
                    ProjectIssue::OPEN => 'Open',
                    ProjectIssue::IN_PROGRESS => 'In Progress',
                    ProjectIssue::WAITING => 'Waiting',
                    ProjectIssue::RESOLVED => 'Resolved, to Verify',
                    ProjectIssue::CLOSED => 'Closed',
                ]),
                SelectFilter::make('category')->options(ProjectIssue::CATEGORIES),
                TernaryFilter::make('blocks_progress')->label('Blockers'),
            ])
            ->headerActions([
                Action::make('raise')
                    ->label('Raise Issue')
                    ->icon('heroicon-m-plus')
                    ->visible(fn (): bool => $this->canWork())
                    ->schema([
                        Select::make('category')->options(ProjectIssue::CATEGORIES)->required(),
                        Select::make('priority')->options(ProjectIssue::PRIORITIES)->default('medium')->required(),
                        Textarea::make('description')
                            ->label('Description and Impact')
                            ->helperText('What is wrong, and its effect on cost, scope, quality, schedule or the donor\'s restriction.')
                            ->required()
                            ->rows(3),
                        Toggle::make('blocks_progress')
                            ->label('This Blocks the Well (Put It On Hold)')
                            ->helperText('The stage cannot move until the issue is verified as fixed, or the hold is lifted by exception.'),
                        Select::make('owner_id')->label('Owner')->options(fn (): array => self::staff())->searchable()
                            ->required(fn (callable $get): bool => (bool) $get('blocks_progress')),
                        DatePicker::make('target_date')->label('Target Resolution Date')
                            ->required(fn (callable $get): bool => (bool) $get('blocks_progress')),
                        Textarea::make('action_plan')->label('Action Plan')->rows(2),
                    ])
                    ->action(function (array $data): void {
                        $issue = null;

                        if (DomainStep::attempt(function () use ($data, &$issue) {
                            $issue = app(RaiseProjectIssue::class)->handle($this->project(), $data);
                        })) {
                            $this->done("{$issue->reference} raised");
                        }
                    }),
            ])
            ->recordActions([ActionGroup::make([
                Action::make('work')
                    ->label('Update')
                    ->icon('heroicon-o-pencil-square')
                    ->visible(fn (ProjectIssue $record): bool => $this->canWork() && $record->isUnresolved())
                    ->fillForm(fn (ProjectIssue $record): array => $record->only(['status', 'priority', 'owner_id', 'target_date', 'action_plan']))
                    ->schema([
                        Select::make('status')->options([
                            ProjectIssue::OPEN => 'Open',
                            ProjectIssue::IN_PROGRESS => 'In Progress',
                            ProjectIssue::WAITING => 'Waiting on Someone Outside',
                        ])->required(),
                        Select::make('priority')->options(ProjectIssue::PRIORITIES)->required(),
                        Select::make('owner_id')->label('Owner')->options(fn (): array => self::staff())->searchable(),
                        DatePicker::make('target_date')->label('Target Resolution Date'),
                        Textarea::make('action_plan')->label('Action Plan')->rows(3),
                    ])
                    ->action(function (ProjectIssue $record, array $data): void {
                        if (DomainStep::attempt(fn () => app(WorkProjectIssue::class)->handle($record, $data))) {
                            $this->done("{$record->reference} updated");
                        }
                    }),

                Action::make('escalate')
                    ->label('Escalate')
                    ->icon('heroicon-o-arrow-trending-up')
                    ->color('warning')
                    ->visible(fn (ProjectIssue $record): bool => $this->canWork() && $record->isUnresolved())
                    ->schema([
                        Select::make('to')
                            ->label('Escalate To')
                            ->options(fn (): array => collect(self::staff())->except(auth()->id())->all())
                            ->searchable()
                            ->required(),
                    ])
                    ->action(function (ProjectIssue $record, array $data): void {
                        if (DomainStep::attempt(fn () => app(EscalateProjectIssue::class)->handle($record, User::findOrFail($data['to'])))) {
                            $this->done("{$record->reference} escalated");
                        }
                    }),

                Action::make('resolve')
                    ->label('Mark Resolved')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->visible(fn (ProjectIssue $record): bool => $this->canWork() && $record->isUnresolved())
                    ->modalDescription('Someone then verifies the fix. A blocker keeps the well On Hold until they do.')
                    ->schema([Textarea::make('resolution')->label('What Was Done, and the Evidence')->required()->rows(3)])
                    ->action(function (ProjectIssue $record, array $data): void {
                        if (DomainStep::attempt(fn () => app(ResolveProjectIssue::class)->handle($record, $data['resolution'] ?? null))) {
                            $this->done("{$record->reference} resolved");
                        }
                    }),

                Action::make('verify')
                    ->label('Verify')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->visible(fn (ProjectIssue $record): bool => ! $this->project()->isArchived()
                        && $record->status === ProjectIssue::RESOLVED
                        && IssueRegister::mayVerify(auth()->user()))
                    ->modalDescription(fn (ProjectIssue $record): string => "Resolution given: {$record->resolution}")
                    ->schema([
                        Toggle::make('fixed')->label('The Issue Is Fixed')->default(true)->live(),
                        Textarea::make('note')
                            ->label('What is still wrong?')
                            ->visible(fn (callable $get): bool => ! $get('fixed'))
                            ->required(fn (callable $get): bool => ! $get('fixed'))
                            ->rows(2),
                    ])
                    ->action(function (ProjectIssue $record, array $data): void {
                        $fixed = (bool) ($data['fixed'] ?? true);

                        if (DomainStep::attempt(fn () => app(VerifyProjectIssue::class)->handle($record, auth()->user(), $fixed, $data['note'] ?? null))) {
                            $this->done($fixed ? "{$record->reference} closed" : "{$record->reference} sent back");
                        }
                    }),

                Action::make('liftHold')
                    ->label('Lift Hold by Exception')
                    ->icon('heroicon-o-play')
                    ->color('danger')
                    ->visible(fn (ProjectIssue $record): bool => ! $this->project()->isArchived()
                        && $record->isHolding()
                        && IssueRegister::mayLiftHold(auth()->user()))
                    ->modalDescription('The well can move on while this issue is still worked. Your name and the reason are kept on the issue.')
                    ->schema([Textarea::make('exception')->label('Why may the well proceed?')->required()->rows(3)])
                    ->action(function (ProjectIssue $record, array $data): void {
                        if (DomainStep::attempt(fn () => app(LiftProjectHold::class)->handle($record, auth()->user(), $data['exception'] ?? null))) {
                            $this->done("Hold lifted on {$record->reference}");
                        }
                    }),
            ])
                ->label('Actions')
                ->icon('heroicon-m-ellipsis-vertical')
                ->button()
                ->size('sm')
                ->color('gray'),
            ])
            ->defaultSort('id', 'desc');
    }
}

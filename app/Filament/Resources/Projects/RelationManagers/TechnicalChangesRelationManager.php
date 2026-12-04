<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Domain\Engineering\Actions\DecideChangeRequest;
use App\Domain\Engineering\Models\TechnicalChange;
use App\Enums\PartnerPermission;
use App\Filament\Support\DomainStep;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Change requests on a well (the client's Change Request Template of 19
 * November 2026): site, project type, design, scope, cost, schedule,
 * partner or other, each with its reason, baseline, proposed change and
 * impact, decided by the role that owns that kind of change.
 *
 * It began as the design-change log; those changes are still here, as
 * the "design" type.
 */
class TechnicalChangesRelationManager extends RelationManager
{
    protected static string $relationship = 'technicalChanges';

    protected static ?string $title = 'Change Requests';

    /** A partner login sees this tab only if it is ticked on the login. */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->can('viewTab', [$ownerRecord, PartnerPermission::ViewTechnicalChanges]) ?? false;
    }

    /**
     * Operations or Engineering may raise a change, since either can be the
     * one who finds the well differs from the plan. Finance reviews them and
     * decides the cost ones, but does not raise them (28 November 2026).
     */
    private static function requests(): bool
    {
        $role = auth()->user()?->role;

        return $role !== null && ($role->managesProjects() || $role->approvesEngineering());
    }

    /** Each action carries its own check, as on the other tabs. */
    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('change_type')
                ->label('Change Type')
                ->options(TechnicalChange::TYPES)
                ->default('design')
                ->required(),

            Select::make('engineering_stage_id')
                ->label('Engineering Stage, If Any')
                ->options(fn (): array => $this->getOwnerRecord()
                    ->engineeringStages()
                    ->get()
                    ->mapWithKeys(fn ($s) => [$s->id => $s->stage->label()])
                    ->all())
                ->searchable(),

            Textarea::make('technical_justification')
                ->label('Reason')
                ->helperText('Why the change is needed.')
                ->required()->rows(2)->columnSpanFull(),

            Textarea::make('original_specification')
                ->label('Approved Baseline')
                ->helperText('The scope, location, budget or schedule as approved.')
                ->required()->rows(2),

            Textarea::make('revised_specification')
                ->label('Proposed Change')
                ->helperText('What will change, and the proposed values.')
                ->required()->rows(2),

            Section::make('Impact')
                ->columnSpanFull()
                ->columns(2)
                ->compact()
                ->schema([
                    TextInput::make('cost_impact')
                        ->label('Cost Impact')
                        ->numeric()
                        ->prefix('$')
                        ->helperText('Increase, or a negative amount for a decrease. Moves the approved budget once approved.'),
                    TextInput::make('funding_source')->label('Source of Funds')->maxLength(255),
                    TextInput::make('schedule_impact_days')
                        ->label('Schedule Impact (Days)')
                        ->numeric()
                        ->integer()
                        ->helperText('Moves the current stage\'s target date once approved.'),
                    Toggle::make('is_major')->label('Major Change')->helperText('Alters cost or scope materially.'),
                    Textarea::make('donor_restriction_impact')->label('Donor Restriction Impact')->rows(2),
                    Textarea::make('compliance_impact')->label('Technical / Compliance Impact')->rows(2),
                    Textarea::make('evidence')->label('Supporting Evidence')->helperText('Links to files, quotes or reports.')->rows(2)->columnSpanFull(),
                ]),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['approvedBy', 'requestedBy']))
            ->columns([
                TextColumn::make('reference')
                    ->label('Request')
                    ->weight('medium')
                    ->description(fn (TechnicalChange $record): string => $record->typeLabel()),

                TextColumn::make('revised_specification')
                    ->label('Proposed Change')
                    ->limit(60)
                    ->wrap()
                    ->description(fn (TechnicalChange $record): ?string => $record->engineeringStage?->stage?->label()),

                TextColumn::make('cost_impact')
                    ->label('Cost')
                    ->money('USD')
                    ->placeholder('—'),

                TextColumn::make('schedule_impact_days')
                    ->label('Schedule')
                    ->formatStateUsing(fn (?int $state): string => $state === null ? '—' : sprintf('%+d days', $state))
                    ->placeholder('—'),

                IconColumn::make('is_major')->label('Major')->boolean(),

                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => str((string) $state)->headline()->toString())
                    ->color(fn (?string $state): string => match ($state) {
                        TechnicalChange::APPROVED => 'success',
                        TechnicalChange::REJECTED => 'danger',
                        default => 'warning',
                    }),

                TextColumn::make('approvedBy.name')
                    ->label('Decided By')
                    ->placeholder('—')
                    ->description(fn (TechnicalChange $record): ?string => $record->approved_at?->format('d M Y')),
            ])
            ->filters([
                SelectFilter::make('change_type')->label('Type')->options(TechnicalChange::TYPES),
                SelectFilter::make('status')->options([
                    TechnicalChange::PENDING => 'Pending',
                    TechnicalChange::APPROVED => 'Approved',
                    TechnicalChange::REJECTED => 'Rejected',
                ]),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Request Change')
                    ->modalWidth('4xl')
                    ->visible(fn (): bool => self::requests() && ! $this->getOwnerRecord()->isArchived())
                    ->mutateDataUsing(function (array $data): array {
                        $data['status'] = TechnicalChange::PENDING;
                        $data['requested_by'] = Auth::id();
                        $data['requested_at'] = now();

                        return $data;
                    }),
            ])
            ->recordActions([ActionGroup::make([
                Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->visible(fn (?TechnicalChange $r): bool => $r !== null
                        && $r->status === TechnicalChange::PENDING
                        && ! $this->getOwnerRecord()->isArchived()
                        && DecideChangeRequest::mayDecide($r, auth()->user()))
                    ->modalDescription('An approved cost or schedule impact moves the budget or the target date; the values it replaces are kept on the request.')
                    ->schema([Textarea::make('decision_note')->label('Rationale')->rows(2)])
                    ->action(function (TechnicalChange $record, array $data): void {
                        if (DomainStep::attempt(fn () => app(DecideChangeRequest::class)->handle($record, auth()->user(), true, $data['decision_note'] ?? null))) {
                            $this->dispatch('project-updated');
                            Notification::make()->success()->title('Change Approved')->send();
                        }
                    }),

                Action::make('reject')
                    ->label('Reject')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->visible(fn (?TechnicalChange $r): bool => $r !== null
                        && $r->status === TechnicalChange::PENDING
                        && ! $this->getOwnerRecord()->isArchived()
                        && DecideChangeRequest::mayDecide($r, auth()->user()))
                    ->schema([Textarea::make('decision_note')->label('Reason')->required()->rows(2)])
                    ->action(function (TechnicalChange $record, array $data): void {
                        if (DomainStep::attempt(fn () => app(DecideChangeRequest::class)->handle($record, auth()->user(), false, $data['decision_note'] ?? null))) {
                            Notification::make()->warning()->title('Change Rejected')->send();
                        }
                    }),
            ])
                ->label('Actions')
                ->icon('heroicon-m-ellipsis-vertical')
                ->button()
                ->size('sm')
                ->color('gray'),
            ])
            ->defaultSort('created_at', 'desc');
    }
}

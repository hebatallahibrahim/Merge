<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Domain\Document\Models\ProjectDocument;
use App\Domain\Engineering\Actions\ApproveEngineeringStage;
use App\Domain\Engineering\Actions\ChooseEngineeringStages;
use App\Domain\Engineering\Actions\SubmitStageDeliverable;
use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\EngineeringTemplate;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Engineering\Models\StageDeliverableDefinition;
use App\Domain\Project\Models\Project;
use App\Domain\Project\States\Cancelled;
use App\Domain\Project\States\Closed;
use App\Filament\Support\DomainStep;
use App\Filament\Support\EvidenceUploads;
use App\Notifications\TeamNotifier;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

/**
 * The engineering checklist for one project.
 *
 * All sixteen stages exist for every project. Which apply comes from the
 * well's template ("Choose stages"); ones that do not are marked as such
 * rather than removed, so the decision stays on the record instead of
 * the stage quietly disappearing.
 */
class EngineeringStagesRelationManager extends RelationManager
{
    protected static string $relationship = 'engineeringStages';

    protected static ?string $title = 'Engineering';

    /**
     * Engineering signs off the stages; Operations runs the project and
     * hands in what the partner sends. Everyone else reads. Which role
     * may sign each gate is checked again in ApproveEngineeringStage.
     */
    private static function canWork(): bool
    {
        $role = auth()->user()?->role;

        return $role !== null && ($role->approvesEngineering() || $role->managesProjects());
    }

    /**
     * Waving a gate through as "not applicable" opens the next phase just
     * as approving it would, so only someone who may sign that gate, and
     * who signs engineering at all, may do it. Ordinary stages stay open
     * to anyone who works the checklist.
     */
    private static function canWaive(ProjectEngineeringStage $stage): bool
    {
        if (! self::canWork()) {
            return false;
        }

        if (! $stage->is_approval_gate) {
            return true;
        }

        $user = auth()->user();

        return ($user?->role?->approvesEngineering() ?? false)
            && app(ApproveEngineeringStage::class)->mayApprove($stage, $user);
    }

    /**
     * Recorded outcomes such as technical acceptance and engineering
     * closure follow the same approver mapping in config/wms.php when the
     * stage has one. An unmapped stage stays open, as it does for gates.
     */
    private static function canRecord(ProjectEngineeringStage $stage): bool
    {
        return self::canWork() && app(ApproveEngineeringStage::class)->mayApprove($stage, auth()->user());
    }

    /**
     * Choosing the stages can take a gate out of a project, which is the
     * same as waiving it, so it is for those who sign engineering off.
     */
    private static function canChooseStages(Project $project): bool
    {
        return (auth()->user()?->role?->approvesEngineering() ?? false)
            && ! $project->status instanceof Closed
            && ! $project->status instanceof Cancelled;
    }

    private static function definition(mixed $id): ?StageDeliverableDefinition
    {
        return filled($id) ? StageDeliverableDefinition::find($id) : null;
    }

    /** Photos, documents and the like: a link or an uploaded file. */
    private static function takesFiles(mixed $definitionId): bool
    {
        $definition = self::definition($definitionId);

        return $definition === null || (! $definition->isText() && ! $definition->isLink());
    }

    private static function wantsLinks(callable $get): bool
    {
        return (self::definition($get('definition_id'))?->isLink() ?? false)
            || (self::takesFiles($get('definition_id')) && $get('source') === ProjectDocument::SOURCE_LINK);
    }

    /**
     * Picks a template for this well and ticks stages on or off where it
     * differs. Stages with work on them are greyed out: they keep what
     * they have (ChooseEngineeringStages).
     */
    private function chooseStagesAction(): Action
    {
        $project = fn (): Project => $this->getOwnerRecord();

        $locked = fn (): array => $project()->engineeringStages()->withCount('submissions')->get()
            ->filter(fn (ProjectEngineeringStage $s): bool => ChooseEngineeringStages::hasWork($s))
            ->mapWithKeys(fn (ProjectEngineeringStage $s): array => [$s->stage->value => $s->status !== ProjectEngineeringStage::NOT_APPLICABLE])
            ->all();

        return Action::make('chooseStages')
            ->label('Choose stages')
            ->icon('heroicon-o-adjustments-horizontal')
            ->modalWidth('3xl')
            ->modalDescription('Pick the template for this well, then tick or untick stages where this well differs. Greyed-out stages have work on them and stay as they are.')
            ->visible(fn (): bool => self::canChooseStages($project()))
            ->fillForm(fn (): array => [
                'template_id' => $project()->engineering_template_id,
                'stages' => $project()->engineeringStages
                    ->where('requirement', '!=', 'not_applicable')
                    ->map(fn (ProjectEngineeringStage $s): string => $s->stage->value)
                    ->values()->all(),
            ])
            ->schema([
                Select::make('template_id')
                    ->label('Template')
                    ->options(fn (): array => EngineeringTemplate::where('is_active', true)->with('stages')->orderBy('name')->get()
                        ->mapWithKeys(fn (EngineeringTemplate $t): array => [$t->getKey() => "{$t->name} · {$t->summary()}"])
                        ->all())
                    ->placeholder('No template (choose by hand)')
                    ->live()
                    ->afterStateUpdated(function (mixed $state, callable $set) use ($locked) {
                        $template = filled($state) ? EngineeringTemplate::with('stages')->find($state) : null;

                        if ($template === null) {
                            return;
                        }

                        // Stages with work on them keep their tick whatever the template says.
                        $keep = $locked();
                        $stages = array_diff(ChooseEngineeringStages::stagesIn($template), array_keys($keep));

                        $set('stages', array_values([...$stages, ...array_keys(array_filter($keep))]));
                    })
                    ->helperText('Templates are set up under Reference data > Stage templates.'),

                CheckboxList::make('stages')
                    ->label('Stages this well goes through')
                    ->options(collect(EngineeringStage::cases())
                        ->mapWithKeys(fn (EngineeringStage $s): array => [$s->value => "{$s->sequence()}. {$s->label()}"])
                        ->all())
                    ->descriptions(collect(EngineeringStage::cases())
                        ->filter(fn (EngineeringStage $s): bool => $s->isApprovalGate() || $s->isRecordedOutcome())
                        ->mapWithKeys(fn (EngineeringStage $s): array => [$s->value => $s->isApprovalGate() ? 'Approval gate' : 'Recorded before closing'])
                        ->all())
                    ->disableOptionWhen(fn (string $value): bool => array_key_exists($value, $locked()))
                    ->columns(2)
                    ->bulkToggleable(),
            ])
            ->action(function (array $data) use ($project): void {
                $kept = [];

                $done = DomainStep::attempt(function () use ($project, $data, &$kept) {
                    $kept = app(ChooseEngineeringStages::class)->handle(
                        $project(),
                        filled($data['template_id'] ?? null) ? EngineeringTemplate::find($data['template_id']) : null,
                        array_values((array) ($data['stages'] ?? [])),
                    );
                });

                if (! $done) {
                    return;
                }

                $this->dispatch('project-updated');

                Notification::make()->success()
                    ->title('Stages updated')
                    ->body($kept === [] ? null : 'Left as they were, because work has started: '.implode('; ', $kept).'.')
                    ->send();
            });
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('project'))
            ->headerActions([$this->chooseStagesAction()])
            ->description(fn (): ?string => ($template = $this->getOwnerRecord()->engineeringTemplate)
                ? "Template: {$template->name}"
                : null)
            ->columns([
                TextColumn::make('sequence')->label('#')->sortable(),

                // What the stage asks for is listed under it, so nobody has to
                // open anything to see what is still owed.
                TextColumn::make('stage')
                    ->label('Stage')
                    ->formatStateUsing(fn (?EngineeringStage $state): string => $state?->label() ?? '—')
                    ->weight('medium')
                    ->description(fn (ProjectEngineeringStage $record): ?HtmlString => $record->status !== ProjectEngineeringStage::NOT_APPLICABLE
                        && ($items = $record->checklist()) !== []
                            ? new HtmlString(view('filament.projects.stage-checklist', ['items' => $items])->render())
                            : null)
                    ->wrap(),

                TextColumn::make('requirement')
                    ->label('Applies')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'required' => 'Required',
                        'optional' => 'Optional',
                        default => 'N/A',
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'required' => 'danger',
                        'optional' => 'gray',
                        default => 'gray',
                    }),

                IconColumn::make('is_approval_gate')
                    ->label('Gate')
                    ->boolean()
                    ->tooltip('Held by the system until signed off'),

                IconColumn::make('is_recorded_outcome')
                    ->label('External')
                    ->boolean()
                    ->tooltip('Decided outside the system. Recorded here only.'),

                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $state ? str($state)->headline()->toString() : '—')
                    ->color(fn (?string $state): string => match ($state) {
                        ProjectEngineeringStage::APPROVED => 'success',
                        ProjectEngineeringStage::REJECTED => 'danger',
                        ProjectEngineeringStage::SUBMITTED => 'info',
                        ProjectEngineeringStage::IN_PROGRESS => 'warning',
                        ProjectEngineeringStage::NOT_APPLICABLE => 'gray',
                        default => 'gray',
                    }),

                TextColumn::make('deliverables')
                    ->label('Deliverables')
                    ->state(fn (ProjectEngineeringStage $record): ?string => $record->deliverableProgress())
                    ->placeholder('—')
                    ->badge()
                    ->color(fn (ProjectEngineeringStage $record): string => $record->deliverablesComplete() ? 'success' : 'warning'),

                TextColumn::make('approvedBy.name')->label('Approved by')->placeholder('—'),
                TextColumn::make('approved_at')->label('On')->date('d M Y')->placeholder('—'),
            ])
            // The project page shows what is holding the well up, so it is told
            // whenever a stage changes here.
            ->recordActions(array_map(
                fn (Action $action): Action => $action->after(fn () => $this->dispatch('project-updated')),
                [
                    Action::make('start')
                        ->label('Start')
                        ->icon('heroicon-o-play')
                        ->visible(fn (?ProjectEngineeringStage $r): bool => $r !== null && self::canWork() && $r->status === ProjectEngineeringStage::PENDING)
                        ->action(function (ProjectEngineeringStage $record): void {
                            $record->forceFill([
                                'status' => ProjectEngineeringStage::IN_PROGRESS,
                                'started_at' => now(),
                            ])->save();

                            // A gate that asks for nothing is ready the moment it starts.
                            if ($record->is_approval_gate && $record->missingDeliverables() === []) {
                                app(TeamNotifier::class)->readyForApproval($record);
                            }
                        }),

                    // Evidence the stage asks for: photographs, reports, test
                    // results. Each link or file counts once.
                    Action::make('addDeliverable')
                        ->label('Add deliverable')
                        ->icon('heroicon-o-paper-clip')
                        ->visible(fn (?ProjectEngineeringStage $r): bool => $r !== null && self::canWork() && ! $r->isSettled()
                            && $r->applicableDefinitions()->isNotEmpty())
                        // The form follows what the item is: a text item is
                        // written in, a link item takes links only, and the
                        // rest take links or files.
                        ->schema(fn (ProjectEngineeringStage $record): array => [
                            Select::make('definition_id')
                                ->label('What is this?')
                                ->options($record->applicableDefinitions()
                                    ->mapWithKeys(fn (StageDeliverableDefinition $d) => [$d->id => "{$d->name} · {$d->typeLabel()}"
                                        .($d->is_required ? " (needs {$d->minimum_count})" : ' (optional)')])
                                    ->all())
                                ->live()
                                ->required(),
                            Radio::make('source')
                                ->label('How is it stored?')
                                ->options([
                                    ProjectDocument::SOURCE_LINK => 'Links (Drive, or anywhere else)',
                                    ProjectDocument::SOURCE_UPLOAD => 'Upload files',
                                ])
                                ->default(ProjectDocument::SOURCE_LINK)
                                ->live()
                                ->visible(fn (callable $get): bool => self::takesFiles($get('definition_id')))
                                ->required(fn (callable $get): bool => self::takesFiles($get('definition_id'))),
                            Textarea::make('links')
                                ->label('Links, one per line')
                                ->rows(4)
                                ->visible(fn (callable $get): bool => self::wantsLinks($get))
                                ->required(fn (callable $get): bool => self::wantsLinks($get)),
                            FileUpload::make('uploads')
                                ->label('Files')
                                ->multiple()
                                ->disk('public')
                                ->directory('project-documents')
                                ->acceptedFileTypes(EvidenceUploads::ACCEPTED_TYPES)
                                ->maxSize(EvidenceUploads::MAX_KILOBYTES)
                                ->visible(fn (callable $get): bool => self::takesFiles($get('definition_id')) && $get('source') === ProjectDocument::SOURCE_UPLOAD)
                                ->required(fn (callable $get): bool => self::takesFiles($get('definition_id')) && $get('source') === ProjectDocument::SOURCE_UPLOAD),
                            Textarea::make('text')
                                ->label('Answer')
                                ->rows(4)
                                ->visible(fn (callable $get): bool => self::definition($get('definition_id'))?->isText() ?? false)
                                ->required(fn (callable $get): bool => self::definition($get('definition_id'))?->isText() ?? false),
                            Textarea::make('note')->rows(2),
                        ])
                        ->action(function (ProjectEngineeringStage $record, array $data): void {
                            $added = 0;
                            $definition = StageDeliverableDefinition::findOrFail($data['definition_id']);
                            $source = $definition->isLink() ? ProjectDocument::SOURCE_LINK : ($data['source'] ?? null);

                            $done = DomainStep::attempt(function () use ($record, $data, $definition, $source, &$added) {
                                $added = app(SubmitStageDeliverable::class)->handle(
                                    stage: $record,
                                    definition: $definition,
                                    links: $source === ProjectDocument::SOURCE_LINK
                                        ? preg_split('/\R/', (string) ($data['links'] ?? '')) : [],
                                    uploads: $source === ProjectDocument::SOURCE_UPLOAD
                                        ? array_values((array) ($data['uploads'] ?? [])) : [],
                                    note: $data['note'] ?? null,
                                    text: $data['text'] ?? null,
                                );
                            });

                            if (! $done) {
                                return;
                            }

                            Notification::make()->success()
                                ->title($added === 1 ? '1 item added' : "{$added} items added")
                                ->body($definition->isText() ? null : 'Also filed under Documents.')
                                ->send();
                        }),

                    // Stages the system holds until signed off. Approving also
                    // accepts the deliverables handed in for the stage.
                    Action::make('approve')
                        ->label('Approve')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->visible(fn (?ProjectEngineeringStage $r): bool => $r !== null && self::canWork() && ! $r->isSettled()
                            && ! $r?->is_recorded_outcome)
                        ->schema([Textarea::make('note')->rows(2)])
                        ->action(function (ProjectEngineeringStage $record, array $data): void {
                            if (! DomainStep::attempt(fn () => app(ApproveEngineeringStage::class)->handle($record, $data['note'] ?? null))) {
                                return;
                            }

                            Notification::make()->success()->title('Stage approved')->send();
                        }),

                    // Stages decided in the field. Nothing is checked; the
                    // date and who was involved are what matter.
                    Action::make('recordDone')
                        ->label('Mark as done')
                        ->icon('heroicon-o-pencil-square')
                        ->color('success')
                        ->visible(fn (?ProjectEngineeringStage $r): bool => $r !== null && self::canRecord($r) && ! $r->isSettled()
                            && (bool) $r?->is_recorded_outcome)
                        ->schema([
                            DatePicker::make('completed_at')->label('Date')->default(now())->required(),
                            Textarea::make('note')
                                ->label('Who signed off, and any detail')
                                ->rows(2),
                        ])
                        ->action(function (ProjectEngineeringStage $record, array $data): void {
                            $record->forceFill([
                                'status' => ProjectEngineeringStage::APPROVED,
                                'completed_at' => $data['completed_at'],
                                'approved_by' => auth()->id(),
                                'approved_at' => now(),
                                'note' => $data['note'] ?? null,
                            ])->save();

                            Notification::make()->success()->title('Recorded')->send();
                        }),

                    Action::make('reject')
                        ->label('Reject')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->visible(fn (?ProjectEngineeringStage $r): bool => $r !== null && self::canWork() && ! $r->isSettled())
                        ->schema([
                            Textarea::make('rejection_reason')->label('Reason')->required()->rows(3),
                        ])
                        ->action(function (ProjectEngineeringStage $record, array $data): void {
                            $record->forceFill([
                                'status' => ProjectEngineeringStage::REJECTED,
                                'rejection_reason' => $data['rejection_reason'],
                            ])->save();

                            app(TeamNotifier::class)->stageRejected($record, $data['rejection_reason']);

                            Notification::make()->warning()->title('Stage rejected')->send();
                        }),

                    Action::make('notApplicable')
                        ->label('Not applicable')
                        ->icon('heroicon-o-minus-circle')
                        ->color('gray')
                        ->visible(fn (?ProjectEngineeringStage $r): bool => $r !== null && self::canWaive($r) && ! $r->isSettled())
                        ->schema([
                            Textarea::make('note')
                                ->label('Why does this stage not apply?')
                                ->required()->rows(2),
                        ])
                        ->action(function (ProjectEngineeringStage $record, array $data): void {
                            $record->forceFill([
                                'status' => ProjectEngineeringStage::NOT_APPLICABLE,
                                'note' => $data['note'],
                                'completed_at' => now(),
                            ])->save();
                        }),
                ]))
            ->defaultSort('sequence')
            ->paginated(false);
    }
}

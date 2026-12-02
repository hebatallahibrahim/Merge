<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Domain\Document\Models\ProjectDocument;
use App\Domain\Engineering\Actions\ApproveEngineeringStage;
use App\Domain\Engineering\Actions\ChooseEngineeringStages;
use App\Domain\Engineering\Actions\RemoveEngineeringTemplate;
use App\Domain\Engineering\Actions\SaveFieldForm;
use App\Domain\Engineering\Actions\SaveStagesAsTemplate;
use App\Domain\Engineering\Actions\SetStageRequirements;
use App\Domain\Engineering\Actions\SubmitStageDeliverable;
use App\Domain\Engineering\Actions\UpdateEngineeringTemplate;
use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\EngineeringTemplate;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Engineering\Models\StageDeliverableDefinition;
use App\Domain\Engineering\Models\WellTypeStage;
use App\Domain\Engineering\Support\FieldFormCatalogue;
use App\Domain\Project\Models\Project;
use App\Domain\Project\States\Cancelled;
use App\Domain\Project\States\Closed;
use App\Enums\StaffPermission;
use App\Filament\Support\DomainStep;
use App\Filament\Support\EvidenceUploads;
use App\Filament\Support\FieldFormSchema;
use App\Notifications\TeamNotifier;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Group;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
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

    /** "Custom stages" in the stage chooser: no template, ticked by hand. */
    private const CUSTOM = 'custom';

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
     * Who may hand in evidence for this well: those who work the checklist,
     * and the partner building it (6 November 2026), which then sends the
     * stage for review rather than signing it off.
     */
    private function canHandIn(): bool
    {
        return auth()->user()?->can('submitEvidence', $this->getOwnerRecord()) ?? false;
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

        // Technical acceptance and the like are recorded, not approved, but
        // they hold the well open just the same: waiving one is for whoever
        // may record it, or Operations could close a well Engineering has
        // not accepted.
        if ($stage->is_recorded_outcome && ! $stage->is_approval_gate) {
            return self::canRecord($stage);
        }

        if (! $stage->is_approval_gate) {
            return true;
        }

        // Signing a gate is a tick any role can be given, but waving one
        // through stays with Engineering (user's decision, 29 November
        // 2026): Operations signs permits and closure, it does not skip them.
        return (auth()->user()?->role?->approvesEngineering() ?? false)
            && self::canSign($stage);
    }

    /**
     * Signing a gate or recording an outcome: whoever has its tick on the
     * Staff screen (29 November 2026), whatever their role. A stage with
     * no tick of its own stays with those who work the checklist.
     */
    private static function canSign(ProjectEngineeringStage $stage): bool
    {
        $user = auth()->user();

        if ($user === null || $user->isPartner() || ($user->role?->isReadOnly() ?? true)) {
            return false;
        }

        return app(ApproveEngineeringStage::class)->mayApprove($stage, $user)
            && (StaffPermission::forGate($stage->stage) !== null || self::canWork());
    }

    /**
     * Recorded outcomes such as technical acceptance and engineering
     * closure follow the same approver mapping in config/wms.php when the
     * stage has one. An unmapped stage stays open, as it does for gates.
     */
    private static function canRecord(ProjectEngineeringStage $stage): bool
    {
        return self::canSign($stage);
    }

    /**
     * Turning a gate or a recorded outcome down is a decision on it, so
     * it is for whoever may sign it. Ordinary stages stay open to anyone
     * who works the checklist.
     */
    private static function canReject(ProjectEngineeringStage $stage): bool
    {
        if (! self::canWork()) {
            return false;
        }

        return ! ($stage->is_approval_gate || $stage->is_recorded_outcome)
            || app(ApproveEngineeringStage::class)->mayApprove($stage, auth()->user());
    }

    /**
     * Choosing the stages can take a gate out of a project, which is the
     * same as waiving it, so it is for those who sign engineering off.
     */
    private static function canChooseStages(Project $project): bool
    {
        return (auth()->user()?->role?->approvesEngineering() ?? false)
            && ! $project->status instanceof Closed
            && ! $project->status instanceof Cancelled
            && ! $project->isArchived();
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

    /** "How is it stored?" for an item filled in on screen. */
    private const SOURCE_FORM = 'form';

    /**
     * The on-screen form that hands this item in, if it has one. A form
     * tied to another stage would file its record there, so it is not
     * offered here.
     *
     * @return array<string, mixed>|null
     */
    private static function screenForm(mixed $definitionId, ProjectEngineeringStage $stage): ?array
    {
        $form = FieldFormCatalogue::find(self::definition($definitionId)?->form_code);

        return $form !== null && ($form['stage'] === null || $form['stage'] === $stage->stage) ? $form : null;
    }

    private static function wantsLinks(callable $get): bool
    {
        return (self::definition($get('definition_id'))?->isLink() ?? false)
            || (self::takesFiles($get('definition_id')) && $get('source') === ProjectDocument::SOURCE_LINK);
    }

    /**
     * The well's stages, picked in one window: one of the two ready-made
     * templates (large well, all sixteen; small well, four) or "Custom",
     * ticking stages by hand. Under each stage is what it asks for, so
     * the choice is made knowing what the partner will owe. Stages with
     * work on them are greyed out: they keep what they have
     * (ChooseEngineeringStages).
     */
    private function chooseStagesAction(): Action
    {
        $project = fn (): Project => $this->getOwnerRecord();

        $locked = fn (): array => $project()->engineeringStages()->withCount('submissions')->get()
            ->filter(fn (ProjectEngineeringStage $s): bool => ChooseEngineeringStages::hasWork($s))
            ->mapWithKeys(fn (ProjectEngineeringStage $s): array => [$s->stage->value => $s->status !== ProjectEngineeringStage::NOT_APPLICABLE])
            ->all();

        // What a template would tick, with stages that have work keeping theirs.
        $ticksFor = function (EngineeringTemplate $template) use ($locked): array {
            $keep = $locked();
            $stages = array_diff(ChooseEngineeringStages::stagesIn($template), array_keys($keep));

            return array_values([...$stages, ...array_keys(array_filter($keep))]);
        };

        $template = fn (mixed $id): ?EngineeringTemplate => filled($id) && $id !== self::CUSTOM
            ? EngineeringTemplate::with('stages')->find($id)
            : null;

        return Action::make('chooseStages')
            ->label('Choose stages')
            ->icon('heroicon-o-adjustments-horizontal')
            ->modalHeading('Engineering stages for this well')
            ->modalDescription('Pick a template, or Custom to tick the stages yourself. Under each stage is what it asks for. Greyed-out stages have work on them and stay as they are.')
            // Fits the screen: the stage list scrolls between a header and an
            // Apply button that stay in view.
            ->modalWidth('5xl')
            ->stickyModalHeader()
            ->stickyModalFooter()
            ->modalSubmitActionLabel('Apply')
            ->visible(fn (): bool => self::canChooseStages($project()))
            ->fillForm(fn (): array => [
                'template_id' => $project()->engineering_template_id ?? self::CUSTOM,
                'stages' => $project()->engineeringStages
                    ->where('requirement', '!=', 'not_applicable')
                    ->map(fn (ProjectEngineeringStage $s): string => $s->stage->value)
                    ->values()->all(),
                'optional' => $project()->engineeringStages
                    ->where('requirement', 'optional')
                    ->map(fn (ProjectEngineeringStage $s): string => $s->stage->value)
                    ->values()->all(),
            ])
            ->schema([
                Radio::make('template_id')
                    ->label('Template')
                    ->options(fn (): array => EngineeringTemplate::where('is_active', true)->orderBy('id')->pluck('name', 'id')->all()
                        + [self::CUSTOM => 'Custom stages'])
                    ->descriptions(fn (): array => EngineeringTemplate::where('is_active', true)->with('stages')->orderBy('id')->get()
                        ->mapWithKeys(fn (EngineeringTemplate $t): array => [$t->getKey() => $t->summary()])
                        ->all()
                        + [self::CUSTOM => 'Tick the stages this well goes through'])
                    ->columns(3)
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (mixed $state, callable $set) use ($template, $ticksFor) {
                        if (($chosen = $template($state)) !== null) {
                            $set('stages', $ticks = $ticksFor($chosen));
                            $set('optional', array_values(array_filter($ticks,
                                fn (string $s): bool => $chosen->requirementFor(EngineeringStage::from($s)) === WellTypeStage::OPTIONAL)));
                        }
                    }),

                CheckboxList::make('stages')
                    ->label('Stages this well goes through')
                    ->options(collect(EngineeringStage::cases())
                        ->mapWithKeys(fn (EngineeringStage $s): array => [$s->value => "{$s->sequence()}. {$s->label()}"])
                        ->all())
                    ->descriptions(fn (callable $get): array => collect(EngineeringStage::cases())
                        ->mapWithKeys(fn (EngineeringStage $s): array => [
                            $s->value => self::asksFor($s, $template($get('template_id')), $project()->well_type_id),
                        ])
                        ->filter()
                        ->all())
                    ->disableOptionWhen(fn (string $value): bool => array_key_exists($value, $locked()))
                    // Greyed-out stages stay ticked, and Filament would reject
                    // a ticked disabled box. ChooseEngineeringStages leaves
                    // those stages alone whatever comes back for them.
                    ->in(array_map(fn (EngineeringStage $s): string => $s->value, EngineeringStage::cases()))
                    ->columns(['default' => 1, 'md' => 2, 'xl' => 3])
                    ->bulkToggleable()
                    ->live()
                    // Ticking differently from the template is a custom choice.
                    ->afterStateUpdated(function (mixed $state, callable $get, callable $set) use ($template, $ticksFor) {
                        $chosen = $template($get('template_id'));
                        $ticked = collect((array) $state)->sort()->values()->all();

                        if ($chosen !== null && collect($ticksFor($chosen))->sort()->values()->all() !== $ticked) {
                            $set('template_id', self::CUSTOM);
                        }

                        // An unticked stage cannot stay marked optional.
                        $set('optional', array_values(array_intersect((array) $get('optional'), (array) $state)));
                    }),

                // The client's "required or not" for each chosen stage, set in
                // the same window. Unticked here means required.
                CheckboxList::make('optional')
                    ->label('Which of these are optional?')
                    ->helperText('Leave unticked for required. An optional stage owes nothing and does not hold the well up.')
                    ->options(fn (callable $get): array => collect(EngineeringStage::cases())
                        ->filter(fn (EngineeringStage $s): bool => in_array($s->value, (array) $get('stages'), true))
                        ->mapWithKeys(fn (EngineeringStage $s): array => [$s->value => "{$s->sequence()}. {$s->label()}"])
                        ->all())
                    ->disableOptionWhen(fn (string $value): bool => array_key_exists($value, $locked()))
                    ->in(array_map(fn (EngineeringStage $s): string => $s->value, EngineeringStage::cases()))
                    ->visible(fn (callable $get): bool => (array) $get('stages') !== [])
                    ->columns(['default' => 1, 'md' => 2, 'xl' => 4])
                    ->live()
                    ->afterStateUpdated(function (callable $get, callable $set) use ($template) {
                        // Marking a stage differently from the template is a custom choice too.
                        if (($chosen = $template($get('template_id'))) !== null) {
                            $differs = collect((array) $get('stages'))->contains(fn (string $s): bool => in_array($s, (array) $get('optional'), true)
                                !== ($chosen->requirementFor(EngineeringStage::from($s)) === WellTypeStage::OPTIONAL));

                            if ($differs) {
                                $set('template_id', self::CUSTOM);
                            }
                        }
                    }),

                // A custom set can be kept under a name and picked again for
                // the next well like it (SaveStagesAsTemplate).
                Toggle::make('save_template')
                    ->label('Save these stages as a template')
                    ->helperText('It will appear next to Full well and Small well for every project.')
                    ->visible(fn (callable $get): bool => $get('template_id') === self::CUSTOM && (array) $get('stages') !== [])
                    ->live(),

                TextInput::make('template_name')
                    ->label('Template name')
                    ->placeholder('e.g. Medium well (8 stages)')
                    ->maxLength(255)
                    ->unique(EngineeringTemplate::class, 'name')
                    ->validationMessages(['unique' => 'There is already a template with this name.'])
                    ->visible(fn (callable $get): bool => $get('template_id') === self::CUSTOM && (bool) $get('save_template'))
                    ->required(fn (callable $get): bool => $get('template_id') === self::CUSTOM && (bool) $get('save_template')),
            ])
            ->action(function (array $data) use ($project, $template): void {
                $kept = [];
                $saved = null;
                $stages = array_values((array) ($data['stages'] ?? []));
                $optional = array_values((array) ($data['optional'] ?? []));

                $done = DomainStep::attempt(function () use ($project, $data, $template, $stages, $optional, &$kept, &$saved) {
                    DB::transaction(function () use ($project, $data, $template, $stages, $optional, &$kept, &$saved) {
                        $chosen = $template($data['template_id'] ?? null);

                        if ($chosen === null && ($data['save_template'] ?? false) && filled($data['template_name'] ?? null)) {
                            $chosen = $saved = app(SaveStagesAsTemplate::class)->handle($data['template_name'], $stages, $optional);
                        }

                        $kept = app(ChooseEngineeringStages::class)->handle($project(), $chosen, $stages, $optional);
                    });
                });

                if (! $done) {
                    return;
                }

                $this->dispatch('project-updated');

                Notification::make()->success()
                    ->title($saved ? "Stages updated and saved as \"{$saved->name}\"" : 'Stages updated')
                    ->body($kept === [] ? null : 'Left as they were, because work has started: '.implode('; ', $kept).'.')
                    ->send();
            });
    }

    /** The templates on offer, for picking one to edit or remove. */
    private static function templateOptions(): array
    {
        return EngineeringTemplate::where('is_active', true)->orderBy('id')->pluck('name', 'id')->all();
    }

    private static function stageOptions(): array
    {
        return collect(EngineeringStage::cases())
            ->mapWithKeys(fn (EngineeringStage $s): array => [$s->value => "{$s->sequence()}. {$s->label()}"])
            ->all();
    }

    /**
     * Renames a template and changes its stages, here on the Engineering
     * tab where templates are picked (the client does not want them in
     * the side menu). Wells already on it keep their stages.
     */
    private function editTemplateAction(): Action
    {
        $fill = function (mixed $id, callable $set): void {
            $template = filled($id) ? EngineeringTemplate::with('stages')->find($id) : null;

            if ($template === null) {
                return;
            }

            $stages = ChooseEngineeringStages::stagesIn($template);
            $set('name', $template->name);
            $set('stages', $stages);
            $set('optional', array_values(array_filter($stages,
                fn (string $s): bool => $template->requirementFor(EngineeringStage::from($s)) === WellTypeStage::OPTIONAL)));
        };

        return Action::make('editTemplate')
            ->label('Edit a template')
            ->icon('heroicon-o-pencil-square')
            ->modalHeading('Edit a template')
            ->modalDescription('Wells that pick this template from now on get the new stages. Wells already on it keep theirs.')
            ->modalWidth('5xl')
            ->stickyModalHeader()
            ->stickyModalFooter()
            ->modalSubmitActionLabel('Save template')
            ->visible(fn (): bool => auth()->user()?->role?->approvesEngineering() ?? false)
            ->fillForm(function (): array {
                $template = $this->getOwnerRecord()->engineeringTemplate;

                return ['template_id' => $template?->is_active ? $template->getKey() : null];
            })
            ->schema([
                Select::make('template_id')
                    ->label('Template')
                    ->options(fn (): array => self::templateOptions())
                    ->required()
                    ->live()
                    ->afterStateHydrated(fn (mixed $state, callable $set) => $fill($state, $set))
                    ->afterStateUpdated(fn (mixed $state, callable $set) => $fill($state, $set)),

                TextInput::make('name')
                    ->label('Name')
                    ->required()
                    ->maxLength(255)
                    ->unique(EngineeringTemplate::class, 'name', ignorable: fn (callable $get) => filled($get('template_id')) ? EngineeringTemplate::find($get('template_id')) : null)
                    ->validationMessages(['unique' => 'There is already a template with this name.'])
                    ->visible(fn (callable $get): bool => filled($get('template_id'))),

                CheckboxList::make('stages')
                    ->label('Stages in this template')
                    ->options(self::stageOptions())
                    ->required()
                    ->columns(['default' => 1, 'md' => 2, 'xl' => 3])
                    ->bulkToggleable()
                    ->live()
                    ->afterStateUpdated(fn (mixed $state, callable $get, callable $set) => $set('optional', array_values(array_intersect((array) $get('optional'), (array) $state))))
                    ->visible(fn (callable $get): bool => filled($get('template_id'))),

                CheckboxList::make('optional')
                    ->label('Which of these are optional?')
                    ->helperText('Leave unticked for required.')
                    ->options(fn (callable $get): array => array_intersect_key(self::stageOptions(), array_flip((array) $get('stages'))))
                    ->columns(['default' => 1, 'md' => 2, 'xl' => 4])
                    ->visible(fn (callable $get): bool => filled($get('template_id')) && (array) $get('stages') !== []),
            ])
            ->action(function (array $data): void {
                $template = EngineeringTemplate::findOrFail($data['template_id']);

                app(UpdateEngineeringTemplate::class)->handle(
                    $template,
                    (string) $data['name'],
                    array_values((array) ($data['stages'] ?? [])),
                    array_values((array) ($data['optional'] ?? [])),
                );

                Notification::make()->success()->title("Template \"{$data['name']}\" saved")->send();
            });
    }

    /**
     * Takes a template off the list. One no well has used is deleted; one
     * in use is only hidden, so those wells keep their stages
     * (RemoveEngineeringTemplate).
     */
    private function deleteTemplateAction(): Action
    {
        return Action::make('deleteTemplate')
            ->label('Delete a template')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->modalHeading('Delete a template')
            ->modalDescription('It will no longer be offered. Wells already on it keep their stages.')
            ->modalSubmitActionLabel('Delete')
            ->visible(fn (): bool => auth()->user()?->role?->approvesEngineering() ?? false)
            ->schema([
                Select::make('template_id')
                    ->label('Template')
                    ->options(fn (): array => self::templateOptions())
                    ->required()
                    ->live()
                    ->helperText(function (callable $get): ?string {
                        $template = filled($get('template_id')) ? EngineeringTemplate::withCount('projects')->find($get('template_id')) : null;

                        return match (true) {
                            $template === null => null,
                            $template->projects_count === 1 => '1 well uses this template and will keep its stages.',
                            $template->projects_count > 1 => "{$template->projects_count} wells use this template and will keep their stages.",
                            default => 'No well uses this template.',
                        };
                    }),
            ])
            ->action(function (array $data): void {
                $template = EngineeringTemplate::findOrFail($data['template_id']);
                $name = $template->name;

                app(RemoveEngineeringTemplate::class)->handle($template);

                $this->dispatch('project-updated');

                Notification::make()->success()->title("Template \"{$name}\" deleted")->send();
            });
    }

    /**
     * "Approval gate · Site photographs (Photo, 4) · Survey report (Link)":
     * what a stage asks for under the chosen template, or the general list
     * where the template sets none (and for custom stages).
     */
    private static function asksFor(EngineeringStage $stage, ?EngineeringTemplate $template, ?int $wellTypeId): string
    {
        $own = $template === null ? collect() : StageDeliverableDefinition::where('stage', $stage->value)
            ->whereHas('templateStage', fn ($q) => $q->where('engineering_template_id', $template->getKey()))
            ->orderBy('id')->get();

        $items = $own->isNotEmpty() ? $own : StageDeliverableDefinition::where('stage', $stage->value)
            ->whereNull('engineering_template_stage_id')
            ->where(fn ($q) => $q->whereNull('well_type_id')->orWhere('well_type_id', $wellTypeId))
            ->orderBy('id')->get();

        return collect([
            $stage->isApprovalGate() ? 'Approval gate' : null,
            $stage->isRecordedOutcome() ? 'Recorded before closing' : null,
            ...$items->map(fn (StageDeliverableDefinition $d): string => $d->name.' ('.$d->typeLabel()
                .($d->minimum_count > 1 ? ", {$d->minimum_count}" : '')
                .($d->is_required ? '' : ', optional').')')->all(),
        ])->filter()->implode(' · ');
    }

    public function table(Table $table): Table
    {
        return $table
            // Only the stages this well goes through: the client wants a small
            // well to show its four, not sixteen with twelve marked N/A. The
            // others stay on the record (Choose stages ticks them back on). A
            // stage waived by hand keeps its requirement, so it still shows.
            ->modifyQueryUsing(fn ($query) => $query->with('project')
                ->where('requirement', '!=', WellTypeStage::NOT_APPLICABLE))
            ->headerActions([
                ActionGroup::make([$this->editTemplateAction(), $this->deleteTemplateAction()])
                    ->label('Templates')
                    ->icon('heroicon-m-rectangle-stack')
                    ->button()
                    ->color('gray'),
                $this->chooseStagesAction(),
            ])
            ->description(function (): string {
                $project = $this->getOwnerRecord();
                $used = $project->engineeringStages()->where('requirement', '!=', WellTypeStage::NOT_APPLICABLE)->count();

                return ($project->engineeringTemplate ? "Template: {$project->engineeringTemplate->name}" : 'Custom stages')
                    ." · {$used} of ".count(EngineeringStage::cases()).' stages';
            })
            ->columns([
                TextColumn::make('sequence')->label('#')->sortable(),

                // A short summary under the stage; hovering it shows each item,
                // its kind, and how much is in.
                TextColumn::make('stage')
                    ->label('Stage')
                    ->formatStateUsing(fn (?EngineeringStage $state): string => $state?->label() ?? '—')
                    ->weight('medium')
                    ->description(fn (ProjectEngineeringStage $record): ?HtmlString => $record->status !== ProjectEngineeringStage::NOT_APPLICABLE
                        && ($items = $record->checklist()) !== []
                            ? new HtmlString(view('filament.projects.stage-checklist', [
                                'items' => $items,
                                'title' => "{$record->sequence}. {$record->stage->label()}",
                            ])->render())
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
                        'required' => 'info',
                        'optional' => 'gray',
                        default => 'gray',
                    })
                    // Gate and outside-decision flags sit under the badge rather
                    // than in columns of their own, so the table fits a laptop.
                    ->description(fn (ProjectEngineeringStage $record): ?string => match (true) {
                        $record->is_approval_gate => 'Approval gate',
                        $record->is_recorded_outcome => 'Decided outside',
                        default => null,
                    }),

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

                TextColumn::make('approvedBy.name')
                    ->label('Signed off')
                    ->placeholder('—')
                    ->description(fn (ProjectEngineeringStage $record): ?string => $record->approved_at?->format('d M Y')),
            ])
            // One "Actions" menu per row instead of six links side by side,
            // so the table fits the screen. The project page shows what is
            // holding the well up, so it is told whenever a stage changes.
            ->recordActions([ActionGroup::make(array_map(
                // An archived well's stages are part of the locked record.
                fn (Action $action): Action => $action
                    ->after(fn () => $this->dispatch('project-updated'))
                    ->hidden(fn (): bool => $this->getOwnerRecord()->isArchived()),
                [
                    Action::make('start')
                        ->label('Start')
                        ->icon('heroicon-o-play')
                        ->visible(fn (?ProjectEngineeringStage $r): bool => $r !== null && $this->canHandIn() && $r->status === ProjectEngineeringStage::PENDING)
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
                        ->visible(fn (?ProjectEngineeringStage $r): bool => $r !== null && $this->canHandIn() && ! $r->isSettled()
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
                                // A form item opens on its form; the scanned
                                // paper sheet can still be linked or uploaded.
                                ->afterStateUpdated(function (mixed $state, callable $set) use ($record): void {
                                    $form = self::screenForm($state, $record);
                                    $set('source', $form !== null ? self::SOURCE_FORM : ProjectDocument::SOURCE_LINK);
                                    $set('form', $form !== null
                                        ? FieldFormSchema::blank($form) + ['recorded_by_name' => auth()->user()?->name]
                                        : []);
                                })
                                ->required(),
                            Radio::make('source')
                                ->label('How is it stored?')
                                ->options(fn (callable $get): array => (self::screenForm($get('definition_id'), $record) !== null
                                    ? [self::SOURCE_FORM => 'Fill in the form on screen'] : []) + [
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
                                // Private: opened only through the signed-in route.
                                ->disk('local')
                                ->directory('project-documents')
                                ->acceptedFileTypes(EvidenceUploads::ACCEPTED_TYPES)
                                ->rule(EvidenceUploads::extensionRule())
                                ->maxSize(EvidenceUploads::MAX_KILOBYTES)
                                ->visible(fn (callable $get): bool => self::takesFiles($get('definition_id')) && $get('source') === ProjectDocument::SOURCE_UPLOAD)
                                ->required(fn (callable $get): bool => self::takesFiles($get('definition_id')) && $get('source') === ProjectDocument::SOURCE_UPLOAD),
                            Textarea::make('text')
                                ->label('Answer')
                                ->rows(4)
                                ->visible(fn (callable $get): bool => self::definition($get('definition_id'))?->isText() ?? false)
                                ->required(fn (callable $get): bool => self::definition($get('definition_id'))?->isText() ?? false),
                            Group::make(fn (callable $get): array => ($form = self::screenForm($get('definition_id'), $record)) !== null
                                ? FieldFormSchema::components($form) : [])
                                ->statePath('form')
                                ->visible(fn (callable $get): bool => $get('source') === self::SOURCE_FORM
                                    && self::screenForm($get('definition_id'), $record) !== null),
                            Textarea::make('note')->rows(2)
                                ->visible(fn (callable $get): bool => $get('source') !== self::SOURCE_FORM),
                        ])
                        ->action(function (ProjectEngineeringStage $record, array $data): void {
                            $added = 0;
                            $definition = StageDeliverableDefinition::findOrFail($data['definition_id']);

                            // Handed in as a field form record: it counts as
                            // this item (FieldFormEvidence) and waits for its
                            // check under Field forms, like one filled in there.
                            if (($data['source'] ?? null) === self::SOURCE_FORM && ($form = self::screenForm($definition->getKey(), $record)) !== null) {
                                $saved = null;
                                $answers = (array) ($data['form'] ?? []);

                                $done = DomainStep::attempt(function () use ($record, $form, $answers, &$saved) {
                                    $saved = app(SaveFieldForm::class)->handle(
                                        project: $record->project,
                                        code: $form['code'],
                                        answers: $answers,
                                        submit: true,
                                        recordedByName: $answers['recorded_by_name'] ?? null,
                                    );
                                });

                                if ($done) {
                                    $this->dispatch('project-updated');
                                    Notification::make()->success()
                                        ->title("{$saved->reference()} handed in")
                                        ->body('It counts for this stage and waits for its check under Field forms.')
                                        ->send();
                                }

                                return;
                            }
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

                    // The partner's way of saying "done": the charity checks
                    // what was handed in and approves or rejects it.
                    Action::make('sendForReview')
                        ->label('Send for review')
                        ->icon('heroicon-o-paper-airplane')
                        ->color('info')
                        ->visible(fn (?ProjectEngineeringStage $r): bool => $r !== null && (auth()->user()?->can('sendForReview', $this->getOwnerRecord()) ?? false)
                            && in_array($r->status, [ProjectEngineeringStage::IN_PROGRESS, ProjectEngineeringStage::REJECTED], true))
                        ->requiresConfirmation()
                        ->modalDescription('The charity will check what you have handed in for this stage.')
                        ->action(function (ProjectEngineeringStage $record): void {
                            if (($missing = $record->missingDeliverables()) !== []) {
                                Notification::make()->danger()
                                    ->title('Still needed before review')
                                    ->body(implode("\n", $missing))
                                    ->persistent()
                                    ->send();

                                return;
                            }

                            $record->forceFill(['status' => ProjectEngineeringStage::SUBMITTED])->save();

                            app(TeamNotifier::class)->submittedForReview($record);

                            Notification::make()->success()->title('Sent for review')->send();
                        }),

                    // This well's own say on what the stage needs: the stage
                    // required or optional, and each item required or not.
                    // Engineering's call, as it decides what is enough.
                    Action::make('requirements')
                        ->label('Requirements')
                        ->icon('heroicon-o-adjustments-vertical')
                        ->color('gray')
                        ->modalHeading(fn (ProjectEngineeringStage $record): string => "{$record->sequence}. {$record->stage->label()}")
                        ->modalDescription('For this well only. The template stays as it is for other projects.')
                        ->modalSubmitActionLabel('Save')
                        ->visible(fn (?ProjectEngineeringStage $r): bool => $r !== null && ! $r->isSettled()
                            && (auth()->user()?->role?->approvesEngineering() ?? false)
                            && ! $this->getOwnerRecord()->status instanceof Closed
                            && ! $this->getOwnerRecord()->status instanceof Cancelled)
                        ->fillForm(fn (ProjectEngineeringStage $record): array => [
                            'requirement' => $record->isOptional() ? WellTypeStage::OPTIONAL : WellTypeStage::REQUIRED,
                            'items' => $record->applicableDefinitions()
                                ->mapWithKeys(fn (StageDeliverableDefinition $d): array => [(string) $d->getKey() => (bool) $d->is_required])
                                ->all(),
                        ])
                        ->schema(fn (ProjectEngineeringStage $record): array => [
                            ToggleButtons::make('requirement')
                                ->label('This stage is')
                                ->options([WellTypeStage::REQUIRED => 'Required', WellTypeStage::OPTIONAL => 'Optional'])
                                ->colors([WellTypeStage::REQUIRED => 'info', WellTypeStage::OPTIONAL => 'gray'])
                                ->helperText('An optional stage owes nothing, whatever its items say.')
                                ->inline()
                                ->required(),
                            Fieldset::make('What it asks for')
                                ->columns(1)
                                ->visible($record->applicableDefinitions()->isNotEmpty())
                                ->schema($record->applicableDefinitions()
                                    ->map(fn (StageDeliverableDefinition $d) => Toggle::make("items.{$d->getKey()}")
                                        ->label($d->name)
                                        ->helperText($d->typeLabel().($d->minimum_count > 1 ? " · {$d->minimum_count} needed" : ''))
                                        ->onColor('primary'))
                                    ->all()),
                        ])
                        ->action(function (ProjectEngineeringStage $record, array $data): void {
                            if (! DomainStep::attempt(fn () => app(SetStageRequirements::class)->handle(
                                $record,
                                (string) $data['requirement'],
                                (array) ($data['items'] ?? []),
                            ))) {
                                return;
                            }

                            Notification::make()->success()->title('Requirements saved')->send();
                        }),

                    // Stages the system holds until signed off. Approving also
                    // accepts the deliverables handed in for the stage.
                    Action::make('approve')
                        ->label('Approve')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        // A gate shows Approve only to those ticked to sign it.
                        ->visible(fn (?ProjectEngineeringStage $r): bool => $r !== null && ! $r->isSettled()
                            && ! $r->is_recorded_outcome
                            && ($r->is_approval_gate ? self::canSign($r) : self::canWork()))
                        // Evidence still missing: say what, rather than take
                        // a note that is then refused (found in QA).
                        ->modalDescription(fn (ProjectEngineeringStage $record): ?string => $record->missingDeliverables() === []
                            ? null
                            : 'This stage cannot be approved yet. Still missing: '.implode('; ', $record->missingDeliverables()).'.')
                        ->modalSubmitAction(fn (Action $action, ProjectEngineeringStage $record): Action|false => $record->missingDeliverables() === [] ? $action : false)
                        ->schema(fn (ProjectEngineeringStage $record): array => $record->missingDeliverables() === [] ? [Textarea::make('note')->rows(2)] : [])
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
                        ->visible(fn (?ProjectEngineeringStage $r): bool => $r !== null && self::canReject($r) && ! $r->isSettled())
                        ->schema([
                            Textarea::make('rejection_reason')->label('Reason')->required()->rows(3),
                        ])
                        ->action(function (ProjectEngineeringStage $record, array $data): void {
                            DB::transaction(function () use ($record, $data): void {
                                // What was waiting for review is turned down with
                                // the stage. Left as it was, it still counted, and
                                // Approve went through on the rejected evidence.
                                $record->submissions()->whereNull('reviewed_at')->update([
                                    'is_accepted' => false,
                                    'reviewed_by' => auth()->id(),
                                    'reviewed_at' => now(),
                                ]);

                                $record->forceFill([
                                    'status' => ProjectEngineeringStage::REJECTED,
                                    'rejection_reason' => $data['rejection_reason'],
                                ])->save();
                            });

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
                ->label('Actions')
                ->icon('heroicon-m-ellipsis-vertical')
                ->button()
                ->size('sm')
                ->color('gray'),
            ])
            ->defaultSort('sequence')
            ->paginated(false);
    }
}

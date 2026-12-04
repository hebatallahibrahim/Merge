<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\Tables;

use App\Domain\Contract\Actions\SignContract;
use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Lifecycle\Support\LifecycleDelay;
use App\Domain\Lifecycle\Support\LifecyclePhase;
use App\Domain\Lifecycle\Support\LifecycleSubPhase;
use App\Domain\Lifecycle\Support\StepStatus;
use App\Domain\Lifecycle\Support\WaterWellSteps;
use App\Domain\Project\Actions\AdvanceProjectStage;
use App\Domain\Project\Actions\AssignCountry;
use App\Domain\Project\Actions\CancelProject;
use App\Domain\Project\Actions\CloseProject;
use App\Domain\Project\Actions\ProcessHistoricalImport;
use App\Domain\Project\Actions\RecordProjectFunding;
use App\Domain\Project\Actions\RequestLocationByEmail;
use App\Domain\Project\Actions\StartExecution;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\LocationRequest;
use App\Domain\Project\Models\PaymentStatus;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\Region;
use App\Domain\Project\Models\WellType;
use App\Domain\Project\States\Construction;
use App\Domain\Project\States\Contracted;
use App\Domain\Project\States\CountryAssigned;
use App\Domain\Project\States\DonationReceived;
use App\Domain\Project\States\Drilling;
use App\Domain\Project\States\ImplementerAssigned;
use App\Domain\Project\States\Inauguration;
use App\Domain\Project\States\ProjectState;
use App\Domain\Project\Support\ProjectTimeline;
use App\Domain\Project\Support\WorkStatus;
use App\Domain\Report\Support\KpiExport;
use App\Domain\Report\Support\WellReport;
use App\Enums\UserRole;
use App\Filament\Support\DomainStep;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * The table is a thin shell. Every button delegates to a domain Action,
 * so the rules about what may follow what live in one place and the UI
 * cannot bypass them.
 *
 * Two status columns, not one: operational stage and funding progress
 * are independent, and showing them together is the point.
 */
class ProjectsTable
{
    /** A partner login sees its wells' work, not the gift or funding behind them. */
    private static function forPartner(): bool
    {
        return auth()->user()?->isPartner() ?? false;
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('project_id')->label('Project ID')->searchable()->sortable(),

                // Historical records were typed in and have no gift
                // behind them. Worth seeing at a glance.
                TextColumn::make('entry_source')
                    ->label('Source')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'manual' => 'Manual',
                        'imported' => 'Imported',
                        default => 'Gift',
                    })
                    ->color(fn (?string $state): string => $state === 'gift' || $state === null
                        ? 'success' : 'gray')
                    ->hidden(self::forPartner(...))
                    ->toggleable(),

                // Columns are rendered once before any record is loaded,
                // so every callback here takes a nullable argument.
                TextColumn::make('status')
                    ->label('Stage')
                    ->badge()
                    ->formatStateUsing(fn (?ProjectState $state): string => $state?->label() ?? '—')
                    ->color(fn (?ProjectState $state): string => $state?->color() ?? 'gray')
                    // Archived is kept apart from the stage, so it reads under it.
                    ->description(fn (?Project $record): ?string => $record?->isArchived() ? 'Archived' : null),

                // Kept apart from the stage, as the client asks.
                TextColumn::make('work_status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (?Project $record): ?string => $record ? WorkStatus::of($record)->label() : null)
                    ->color(fn (?Project $record): string => $record ? WorkStatus::of($record)->color() : 'gray')
                    ->description(fn (?Project $record): ?string => match (true) {
                        $record === null => null,
                        ProjectTimeline::isOverdue($record) => 'Overdue since '.ProjectTimeline::targetDate($record)->format('d M Y'),
                        ProjectTimeline::isDueSoon($record) => 'Due '.ProjectTimeline::targetDate($record)->format('d M Y'),
                        default => null,
                    })
                    ->hidden(self::forPartner(...)),

                // Where the well stands in the Unified Program Lifecycle
                // (1 December 2026), one level a column: Phase, Sub-Phase,
                // and the Step with its status under it.
                TextColumn::make('lifecycle_phase')
                    ->label('Phase')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => LifecyclePhase::tryFrom((string) $state)?->label() ?? '—')
                    ->color(fn (?string $state): string => LifecyclePhase::tryFrom((string) $state)?->color() ?? 'gray')
                    ->toggleable(),

                TextColumn::make('lifecycle_sub_phase')
                    ->label('Sub-Phase')
                    ->formatStateUsing(fn (?string $state): string => ($sub = LifecycleSubPhase::tryFrom((string) $state)) ? $sub->number().'. '.$sub->label() : '—')
                    ->extraHeaderAttributes(['style' => 'min-width: 11rem'])
                    ->wrap()
                    ->toggleable(),

                TextColumn::make('lifecycle_step')
                    ->label('Step')
                    ->formatStateUsing(fn (?string $state): string => WaterWellSteps::find($state)?->label ?? '—')
                    ->weight('medium')
                    ->description(fn (?Project $record): ?string => self::stepStatusLine($record))
                    ->extraHeaderAttributes(['style' => 'min-width: 12rem'])
                    ->wrap()
                    ->toggleable(),

                TextColumn::make('lifecycle_since')
                    ->label('At Step Since')
                    ->since()
                    ->dateTimeTooltip('d M Y')
                    ->color(fn (?Project $record): string => LifecycleDelay::isDelayed($record) ? 'danger' : 'gray')
                    ->description(fn (?Project $record): ?string => LifecycleDelay::isDelayed($record) ? 'Delayed' : null)
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('projectOwner.name')->label('Owner')->placeholder('—')->toggleable()->hidden(self::forPartner(...)),

                TextColumn::make('payment_status')
                    ->label('Funding Status')
                    ->hidden(self::forPartner(...))
                    ->badge()
                    // A finished well keeps its last funding status, which read
                    // "70% funded" on a closed project.
                    ->formatStateUsing(fn (?PaymentStatus $state, ?Project $record): string => $record?->status->isTerminal()
                        ? '—' : ($state?->label() ?? '—'))
                    ->color(fn (?PaymentStatus $state, ?Project $record): string => $record?->status->isTerminal()
                        ? 'gray' : ($state?->color() ?? 'gray')),

                TextColumn::make('engineering_progress')
                    ->label('Engineering')
                    ->badge()
                    ->state(fn (?Project $record): string => self::engineeringSummary($record))
                    ->color(fn (?Project $record): string => self::engineeringColour($record)),

                TextColumn::make('country.name')->label('Country')->placeholder('Not set')->sortable(),
                TextColumn::make('wellType.name')->label('Type')->placeholder('—')->toggleable(),
                TextColumn::make('implementer.name')->label('Partner')->placeholder('—')->hidden(self::forPartner(...)),

                TextColumn::make('contracted_amount')
                    ->label('Contracted')
                    ->money('USD')
                    ->placeholder('—')
                    ->toggleable(),

                TextColumn::make('created_at')->label('Received')->date('d M Y')->sortable()->toggleable()->hidden(self::forPartner(...)),
            ])
            // In the order the client listed them (28 November 2026):
            // Source, Stage, Status, Funding, Engineering, Country, Type,
            // Partner, Date. The older queue filters follow.
            ->filters([
                SelectFilter::make('entry_source')
                    ->label('Source')
                    ->multiple()
                    ->hidden(self::forPartner(...))
                    ->options([
                        'gift' => 'From a Gift',
                        'manual' => 'Entered Manually',
                        'imported' => 'Imported',
                    ]),

                SelectFilter::make('status')
                    ->label('Stage')
                    ->multiple()
                    ->options(fn (): array => WellReport::stages()),

                // Worked out, not stored, so it is matched by the same rules
                // as the Status column (WorkStatus::constrain).
                SelectFilter::make('work_status')
                    ->label('Status')
                    ->multiple()
                    ->hidden(self::forPartner(...))
                    ->options(fn (): array => collect(WorkStatus::cases())
                        ->mapWithKeys(fn (WorkStatus $s): array => [$s->value => $s->label()])->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['values'] ?? null)
                        ? $query->where(function (Builder $q) use ($data): void {
                            foreach ($data['values'] as $value) {
                                $q->orWhere(fn (Builder $one) => WorkStatus::constrain($one, WorkStatus::from($value)));
                            }
                        })
                        : $query),

                // The Unified Program Lifecycle: track wells by Phase, Sub-Phase
                // and Step, the step's status, and those past their target time.
                SelectFilter::make('lifecycle_phase')
                    ->label('Phase')
                    ->multiple()
                    ->options(LifecyclePhase::options()),

                SelectFilter::make('lifecycle_sub_phase')
                    ->label('Sub-Phase')
                    ->multiple()
                    ->options(LifecycleSubPhase::groupedOptions()),

                SelectFilter::make('lifecycle_step')
                    ->label('Step')
                    ->multiple()
                    ->searchable()
                    ->options(WaterWellSteps::options()),

                SelectFilter::make('lifecycle_step_status')
                    ->label('Step Status')
                    ->multiple()
                    ->options(StepStatus::options()),

                Filter::make('lifecycle_delayed')
                    ->label('Delayed at Their Step')
                    ->toggle()
                    ->query(fn (Builder $query): Builder => LifecycleDelay::constrain($query)),

                SelectFilter::make('payment_status')
                    ->label('Funding Status')
                    ->multiple()
                    ->hidden(self::forPartner(...))
                    ->options(fn (): array => collect(PaymentStatus::cases())
                        ->mapWithKeys(fn (PaymentStatus $c) => [$c->value => $c->label()])->all()),

                // The Engineering column counts the approval gates settled.
                SelectFilter::make('engineering')
                    ->label('Engineering')
                    ->options([
                        'approved' => 'All Gates Approved',
                        'outstanding' => 'Gates Outstanding',
                        'submitted' => 'Waiting for Approval',
                        'rejected' => 'Sent Back',
                        'none' => 'No Approval Gates',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => self::filterEngineering($query, $data['value'] ?? null)),

                SelectFilter::make('country_id')
                    ->label('Country')
                    ->multiple()
                    ->options(fn (): array => Country::orderBy('name')->pluck('name', 'id')->all())
                    ->searchable(),

                SelectFilter::make('well_type_id')
                    ->label('Type')
                    ->multiple()
                    ->options(fn (): array => WellType::orderBy('name')->pluck('name', 'id')->all()),

                SelectFilter::make('implementer_id')
                    ->label('Partner')
                    ->multiple()
                    ->hidden(self::forPartner(...))
                    ->options(fn (): array => Implementer::orderBy('name')->pluck('name', 'id')->all())
                    ->searchable(),

                // The date the well was received, as in the Received column.
                Filter::make('received')
                    ->label('Date Received')
                    // The gift's date, which partners don't see in the list either.
                    ->hidden(self::forPartner(...))
                    ->schema([
                        DatePicker::make('from')->label('Received From'),
                        DatePicker::make('until')->label('Received Until'),
                    ])
                    ->columns(2)
                    ->columnSpanFull()
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, string $date) => $q->whereDate('projects.created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, string $date) => $q->whereDate('projects.created_at', '<=', $date)))
                    ->indicateUsing(fn (array $data): array => array_values(array_filter([
                        filled($data['from'] ?? null) ? 'Received from '.Carbon::parse($data['from'])->format('d M Y') : null,
                        filled($data['until'] ?? null) ? 'Received until '.Carbon::parse($data['until'])->format('d M Y') : null,
                    ]))),

                Filter::make('on_hold')
                    ->label('On Hold')
                    ->hidden(self::forPartner(...))
                    ->query(fn (Builder $q) => $q->whereHas('issues', fn (Builder $i) => $i->holding())),

                SelectFilter::make('project_owner_id')
                    ->label('Owner')
                    ->relationship('projectOwner', 'name')
                    ->hidden(self::forPartner(...)),

                TernaryFilter::make('archived_at')
                    ->label('Archived')
                    ->nullable()
                    ->placeholder('All projects')
                    ->trueLabel('Archived only')
                    ->falseLabel('Not archived'),

                Filter::make('awaiting_country')
                    ->label('Awaiting Country')
                    ->hidden(self::forPartner(...))
                    ->query(fn (Builder $q) => $q->whereNull('country_id')),

                Filter::make('ready_for_execution')
                    ->label('70% or More Funded')
                    ->hidden(self::forPartner(...))
                    ->query(fn (Builder $q) => $q->whereIn('payment_status', [
                        PaymentStatus::ReadyForExecution->value,
                        PaymentStatus::FullyFunded->value,
                    ])),
            ])
            ->filtersFormColumns(2)
            ->recordActions([
                ActionGroup::make(self::stageActions())->label('Actions')->button()->hidden(self::forPartner(...)),
                ViewAction::make(),
                EditAction::make(),
            ])
            ->headerActions([
                // The list as filtered on screen, with each well's record and money.
                Action::make('exportExcel')
                    ->label('Export to Excel')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('gray')
                    ->hidden(self::forPartner(...))
                    ->action(fn (HasTable $livewire) => KpiExport::projectsDownload($livewire->getFilteredTableQuery())),

                Action::make('importHistorical')
                    ->label('Import Historical Projects')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->color('gray')
                    // Creates projects in bulk, so it belongs to whoever runs
                    // projects. Hidden actions cannot be called either.
                    ->visible(fn (): bool => auth()->user()?->role?->managesProjects() ?? false)
                    ->modalDescription('A workbook with four sheets: Projects, Payments, Engineering and Documents. Nothing is saved unless every sheet checks out.')
                    ->schema([
                        FileUpload::make('file')
                            ->label('Workbook')
                            ->acceptedFileTypes([
                                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                                'application/vnd.ms-excel',
                            ])
                            ->disk('local')
                            ->directory('imports')
                            ->required(),
                        Toggle::make('dry_run')
                            ->label('Check Only, Do Not Save')
                            ->default(true)
                            ->helperText('Leave on for the first run to see what it makes of the file.'),
                    ])
                    ->action(function (array $data): void {
                        $result = app(ProcessHistoricalImport::class)->handle(
                            storage_path('app/private/'.$data['file']),
                            (bool) ($data['dry_run'] ?? true),
                        );

                        if ($result['errors'] !== []) {
                            Notification::make()
                                ->danger()
                                ->title(count($result['errors']).' problem(s) found. Nothing was saved.')
                                ->body(implode("\n", array_slice($result['errors'], 0, 8)))
                                ->persistent()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->success()
                            ->title($data['dry_run']
                                ? 'File checks out. Turn off "check only" to import.'
                                : $result['imported'].' project(s) imported')
                            ->send();
                    }),
            ])
            ->toolbarActions([
                // Each well is checked: an archived one is locked and is skipped.
                BulkActionGroup::make([DeleteBulkAction::make()->authorizeIndividualRecords('delete')]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    /**
     * Counts from the already-loaded relation rather than issuing a new
     * query. Filament evaluates this on a model instance that is not
     * always attached to a query builder.
     */
    /**
     * What still stands between a contracted well and drilling, in the
     * same terms StartExecution refuses it with.
     *
     * @return list<string>
     */
    private static function drillingBlockers(Project $project): array
    {
        return array_map(
            fn (string $gate): string => "{$gate} approval",
            $project->outstandingGates(EngineeringStage::gatesBeforeDrilling()),
        );
    }

    /**
     * The Engineering filter, read from the approval gates the same way as
     * the Engineering column: a gate is settled once approved or marked not
     * applicable.
     */
    private static function filterEngineering(Builder $query, ?string $value): Builder
    {
        $gates = fn (Builder $s) => $s->where('is_approval_gate', true);
        $settled = [ProjectEngineeringStage::APPROVED, ProjectEngineeringStage::NOT_APPLICABLE];

        return match ($value) {
            'approved' => $query->whereHas('engineeringStages', $gates)
                ->whereDoesntHave('engineeringStages', fn (Builder $s) => $gates($s)->whereNotIn('status', $settled)),
            'outstanding' => $query->whereHas('engineeringStages', fn (Builder $s) => $gates($s)->whereNotIn('status', $settled)),
            'submitted' => $query->whereHas('engineeringStages', fn (Builder $s) => $gates($s)->where('status', ProjectEngineeringStage::SUBMITTED)),
            'rejected' => $query->whereHas('engineeringStages', fn (Builder $s) => $gates($s)->where('status', ProjectEngineeringStage::REJECTED)),
            'none' => $query->whereDoesntHave('engineeringStages', $gates),
            default => $query,
        };
    }

    /** "In Progress · 5 days" under the step; "Delayed" when past its target. */
    private static function stepStatusLine(?Project $project): ?string
    {
        $status = StepStatus::tryFrom((string) $project?->lifecycle_step_status);

        if ($status === null) {
            return null;
        }

        $days = $project->lifecycle_since !== null && ! $status->isSettled()
            ? (int) $project->lifecycle_since->diffInDays(now())
            : null;

        return $status->label()
            .($days !== null ? ' · '.$days.' day'.($days === 1 ? '' : 's') : '')
            .(LifecycleDelay::isDelayed($project) ? ' · Delayed' : '');
    }

    private static function engineeringSummary(?Project $project): string
    {
        if ($project === null || ! $project->exists) {
            return '—';
        }

        $gates = $project->engineeringStages->where('is_approval_gate', true);

        if ($gates->isEmpty()) {
            return '—';
        }

        $done = $gates->whereIn('status', ['approved', 'not_applicable'])->count();

        return "{$done} / {$gates->count()} gates";
    }

    /**
     * Green once every approval gate is settled. Reads the loaded
     * relation for the same reason as above.
     */
    private static function engineeringColour(?Project $project): string
    {
        if ($project === null || ! $project->exists) {
            return 'gray';
        }

        $outstanding = $project->engineeringStages
            ->where('is_approval_gate', true)
            ->whereNotIn('status', ['approved', 'not_applicable']);

        return $outstanding->isEmpty() ? 'success' : 'gray';
    }

    /** Choose location: entered by the team, or chosen from an email. */
    private const MANUAL = 'manual';

    private const BY_EMAIL = 'email';

    /** @param  array<string, mixed>  $data */
    private static function sendLocationEmail(Project $record, array $data): void
    {
        $partner = filled($data['implementer_id'] ?? null) ? Implementer::find($data['implementer_id']) : null;

        try {
            $done = DomainStep::attempt(fn () => app(RequestLocationByEmail::class)->handle($record, $data['email'], $partner));
        } catch (TransportExceptionInterface $e) {
            report($e);

            Notification::make()->danger()
                ->title('The Email Could Not Be Sent')
                ->body('Nothing was recorded. Check the site\'s mail settings, then try again.')
                ->persistent()
                ->send();

            return;
        }

        if (! $done) {
            return;
        }

        $sent = Notification::make()->success()
            ->title('Email Sent to '.$data['email'])
            ->body('The project moves on by itself when they choose.');

        // While testing, the email may never leave the site (no mail server
        // yet), so the team gets the email's own button here and plays the
        // partner's part themselves.
        if (config('wms.test_tools')) {
            $sent->persistent()->actions([
                Action::make('openLocationLink')
                    ->label('Open the email\'s link (test)')
                    ->button()
                    ->url(route('choose-location.show', $record->locationRequests()->firstOrFail()->token), shouldOpenInNewTab: true),
            ]);
        }

        $sent->send();
    }

    /** The partner's contact email, or failing that its first login's. */
    private static function partnerEmail(?string $implementerId): ?string
    {
        $partner = filled($implementerId) ? Implementer::find($implementerId) : null;

        return $partner?->contact_email
            ?: $partner?->users()->where('role', UserRole::Partner->value)->value('email');
    }

    /** @return array<int, Action> */
    public static function stageActions(): array
    {
        return [
            // Two ways to place a gift that came without a country
            // (6 November 2026): enter the location here, or email a
            // partner or one of the charity's offices a link to choose it
            // on a map, and the project moves on by itself when they do.
            Action::make('assignCountry')
                ->label('Choose Location')
                ->icon('heroicon-o-map-pin')
                ->modalHeading('Choose Location')
                ->modalDescription(function (?Project $record): string {
                    $last = $record?->locationRequests()->first();

                    return 'Where the well will be built. Enter it here, or send an email so a partner or office chooses it on a map.'
                        .($last ? " Last email sent to {$last->recipient()} on {$last->created_at->format('d M Y')}"
                            .($last->used_at ? ', answered.' : ', not answered yet.') : '');
                })
                ->modalSubmitActionLabel('Save')
                // Whatever is already known (a well opened before gifts with a
                // country moved on by themselves) is filled in, not asked again.
                ->fillForm(fn (?Project $record): array => [
                    'how' => self::MANUAL,
                    'method' => in_array($record?->country_assignment_method, [AssignCountry::DIRECT, AssignCountry::WAITING_LIST], true)
                        ? $record->country_assignment_method : AssignCountry::BY_MANAGER,
                    'country_id' => $record?->country_id,
                    'region_id' => $record?->region_id,
                    'village' => $record?->village,
                    'latitude' => $record?->latitude,
                    'longitude' => $record?->longitude,
                ])
                ->visible(fn (?Project $r): bool => $r !== null && (auth()->user()?->can('manageLifecycle', $r) ?? false) && $r->status instanceof DonationReceived)
                ->schema([
                    Radio::make('how')
                        ->label('How do you want to set it?')
                        ->options([
                            self::MANUAL => 'Enter It Here',
                            self::BY_EMAIL => 'Send an email to choose it on a map',
                        ])
                        ->descriptions([
                            self::BY_EMAIL => 'A partner or one of our offices gets a button; their choice is saved here straight away. The link works once, for '.LocationRequest::VALID_DAYS.' days.',
                        ])
                        ->default(self::MANUAL)
                        ->live()
                        ->required(),

                    Group::make([
                        Select::make('method')
                            ->label('How was this decided?')
                            ->options([
                                AssignCountry::DIRECT => 'Donor Selected It',
                                AssignCountry::BY_MANAGER => 'Assigned by Programme Manager',
                                AssignCountry::WAITING_LIST => 'Taken from the Waiting List',
                            ])
                            ->default(AssignCountry::BY_MANAGER)
                            ->required()
                            ->helperText('Recorded so the choice can be explained later.'),
                        Grid::make(2)->schema([
                            Select::make('country_id')
                                ->label('Country')
                                ->options(fn (): array => Country::where('is_active', true)
                                    ->orderBy('name')->pluck('name', 'id')->all())
                                ->searchable()->required()->live()
                                ->afterStateUpdated(fn (callable $set) => $set('region_id', null)),
                            // Provinces and cities are not all on file, so a new
                            // one can be added from here instead of leaving it out.
                            Select::make('region_id')
                                ->label('Province / City')
                                ->options(fn (callable $get): array => $get('country_id')
                                    ? Region::where('country_id', $get('country_id'))
                                        ->orderBy('name')->pluck('name', 'id')->all()
                                    : [])
                                ->searchable()
                                ->placeholder('Whole country')
                                ->disabled(fn (callable $get): bool => blank($get('country_id')))
                                ->createOptionForm([TextInput::make('name')->label('Province or City')->required()->maxLength(255)])
                                ->createOptionUsing(fn (array $data, callable $get): int => Region::firstOrCreate([
                                    'country_id' => $get('country_id'),
                                    'name' => trim($data['name']),
                                ])->getKey()),
                            TextInput::make('village')
                                ->label('Village / Site')
                                ->maxLength(255)
                                ->columnSpanFull(),
                            TextInput::make('latitude')
                                ->numeric()->minValue(-90)->maxValue(90)
                                ->placeholder('e.g. 25.3960'),
                            TextInput::make('longitude')
                                ->numeric()->minValue(-180)->maxValue(180)
                                ->placeholder('e.g. 68.3578'),
                        ]),
                        Textarea::make('note')->rows(2),
                    ])->visible(fn (callable $get): bool => $get('how') !== self::BY_EMAIL),

                    Group::make([
                        Select::make('implementer_id')
                            ->label('Partner')
                            ->options(fn (): array => Implementer::where('is_active', true)
                                ->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->placeholder('None: one of our offices')
                            ->helperText('A partner may only choose among the countries it builds in.')
                            ->live()
                            ->afterStateUpdated(fn (?string $state, callable $set) => $set('email', self::partnerEmail($state))),
                        TextInput::make('email')
                            ->label('Send To')
                            ->helperText('The partner\'s email is filled in; for an office, type its address.')
                            ->email()
                            ->required()
                            ->maxLength(255),
                    ])->visible(fn (callable $get): bool => $get('how') === self::BY_EMAIL),
                ])
                ->action(function (Project $record, array $data): void {
                    if (($data['how'] ?? self::MANUAL) === self::BY_EMAIL) {
                        self::sendLocationEmail($record, $data);

                        return;
                    }

                    $done = DomainStep::attempt(fn () => app(AssignCountry::class)->handle(
                        project: $record,
                        country: Country::findOrFail($data['country_id']),
                        method: $data['method'],
                        region: isset($data['region_id']) ? Region::find($data['region_id']) : null,
                        village: $data['village'] ?? null,
                        note: $data['note'] ?? null,
                        latitude: filled($data['latitude'] ?? null) ? (float) $data['latitude'] : null,
                        longitude: filled($data['longitude'] ?? null) ? (float) $data['longitude'] : null,
                    ));

                    if (! $done) {
                        return;
                    }

                    Notification::make()->success()
                        ->title('Location Saved')
                        ->send();
                }),

            // Testing only: the same button the choose-location email carries,
            // so the cycle can be tried without a mailbox.
            Action::make('openLocationLink')
                ->label('Open Choose-Location Link (Test)')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->visible(fn (?Project $r): bool => $r !== null && config('wms.test_tools')
                    && (auth()->user()?->can('manageLifecycle', $r) ?? false)
                    // Only a well with an open request has a link: with no
                    // request at all there is nothing to open.
                    && ($request = $r->locationRequests()->first()) !== null
                    && $request->closedReason() === null)
                // Worked out for every row, hidden or not, so a well never sent
                // an email simply has no link.
                ->url(fn (Project $record): ?string => ($token = $record->locationRequests()->value('token'))
                    ? route('choose-location.show', $token) : null, shouldOpenInNewTab: true),

            Action::make('signContract')
                ->label('Contract Partner')
                ->icon('heroicon-o-document-check')
                ->modalDescription('Chooses the partner and signs the contract in one step. The price is copied from the partner\'s agreed rate and does not change afterwards.')
                ->visible(fn (?Project $r): bool => $r !== null
                    && (auth()->user()?->can('manageLifecycle', $r) ?? false)
                    && ($r->status instanceof CountryAssigned || $r->status instanceof ImplementerAssigned))
                ->schema([
                    Select::make('implementer_id')
                        ->label('Partner')
                        ->options(fn (?Project $record): array => Implementer::query()
                            ->whereHas('countries', fn ($q) => $q->whereKey($record?->country_id)
                                ->where('country_implementer.is_active', true))
                            ->where('is_active', true)
                            ->orderBy('name')->pluck('name', 'implementers.id')->all())
                        ->required()
                        ->helperText('Only partners registered in this country.'),
                    TextInput::make('project_title')->maxLength(255),
                    Textarea::make('specifications')->rows(3),
                    Textarea::make('plaque_details')->label('Plaque Details')->rows(2),
                    // The agreement's term, which the partner accepts with it.
                    DatePicker::make('starts_on')->label('Work Starts'),
                    DatePicker::make('ends_on')->label('Work Ends')->afterOrEqual('starts_on'),
                    TextInput::make('override_price')
                        ->label('Price Override')
                        ->numeric()->prefix('$')->minValue(1)
                        ->helperText('Only where no agreement is on file. Normally left empty.'),
                ])
                ->action(function (Project $record, array $data): void {
                    $done = DomainStep::attempt(fn () => app(SignContract::class)->handle(
                        project: $record,
                        implementer: Implementer::findOrFail($data['implementer_id']),
                        specifications: $data['specifications'] ?? null,
                        projectTitle: $data['project_title'] ?? null,
                        plaqueDetails: $data['plaque_details'] ?? null,
                        startsOn: $data['starts_on'] ?? null,
                        endsOn: $data['ends_on'] ?? null,
                        overridePrice: filled($data['override_price'] ?? null)
                            ? (float) $data['override_price'] : null,
                    ));

                    if (! $done) {
                        return;
                    }

                    Notification::make()->success()
                        ->title('Contract Signed')
                        ->body(filled($data['override_price'] ?? null)
                            ? 'Price set by hand: $'.number_format((float) $data['override_price'], 2).'.'
                            : 'Price locked at today\'s agreed rate.')
                        ->send();
                }),

            Action::make('recordFunding')
                ->label('Record Funds Received')
                ->icon('heroicon-o-banknotes')
                ->color('info')
                ->visible(fn (?Project $r): bool => $r !== null && (auth()->user()?->can('recordPayment', $r) ?? false) && ! $r->status->isTerminal())
                ->schema([
                    TextInput::make('amount')->numeric()->prefix('$')->minValue(0.01)->required(),
                    Textarea::make('note')->rows(2),
                ])
                ->action(function (Project $record, array $data): void {
                    $done = DomainStep::attempt(fn () => app(RecordProjectFunding::class)->handle(
                        project: $record,
                        amount: (float) $data['amount'],
                        note: $data['note'] ?? null,
                    ));

                    if (! $done) {
                        return;
                    }

                    Notification::make()->success()
                        ->title('Funding Recorded')
                        ->body('Funding status recalculated.')
                        ->send();
                }),

            // Greyed out, with the reason on hover, until drilling may start:
            // a bright button that only answered with an error was the most
            // confusing thing on the project page.
            Action::make('startExecution')
                ->label('Start Drilling')
                ->icon('heroicon-o-play')
                ->color(fn (?Project $r): string => $r !== null && self::drillingBlockers($r) === [] ? 'success' : 'gray')
                ->disabled(fn (?Project $r): bool => $r === null || self::drillingBlockers($r) !== [])
                ->tooltip(fn (?Project $r): ?string => $r !== null && ($blockers = self::drillingBlockers($r)) !== []
                    ? 'Still needed: '.implode('; ', $blockers)
                    : null)
                ->requiresConfirmation()
                ->modalDescription('The feasibility and permits approvals are signed off. Funding no longer holds drilling; it is tracked on its own.')
                ->visible(fn (?Project $r): bool => $r !== null && (auth()->user()?->can('manageLifecycle', $r) ?? false) && $r->status instanceof Contracted)
                ->action(function (Project $record): void {
                    if (! DomainStep::attempt(fn () => app(StartExecution::class)->handle($record))) {
                        return;
                    }

                    Notification::make()->success()->title('Execution Started')->send();
                }),

            Action::make('toConstruction')
                ->label('Move to Construction')
                ->icon('heroicon-o-arrow-right')
                ->requiresConfirmation()
                ->modalDescription('Construction waits for the post-drilling technical review to be approved.')
                ->visible(fn (?Project $r): bool => $r !== null && (auth()->user()?->can('manageLifecycle', $r) ?? false) && $r->status instanceof Drilling)
                ->action(function (Project $record): void {
                    if (! DomainStep::attempt(fn () => app(AdvanceProjectStage::class)->handle($record, Construction::class))) {
                        return;
                    }

                    Notification::make()->success()->title('Moved to Construction')->send();
                }),

            Action::make('toInauguration')
                ->label('Move to Inauguration')
                ->icon('heroicon-o-sparkles')
                ->requiresConfirmation()
                ->visible(fn (?Project $r): bool => $r !== null && (auth()->user()?->can('manageLifecycle', $r) ?? false) && $r->status instanceof Construction)
                ->action(function (Project $record): void {
                    if (! DomainStep::attempt(fn () => app(AdvanceProjectStage::class)->handle($record, Inauguration::class))) {
                        return;
                    }

                    Notification::make()->success()->title('Moved to Inauguration')->send();
                }),

            Action::make('close')
                ->label('Close Project')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (?Project $r): bool => $r !== null && (auth()->user()?->can('manageLifecycle', $r) ?? false) && $r->status instanceof Inauguration)
                ->modalDescription('Technical acceptance and handover must be recorded first. That is a check against forgetting to note them, not a review of the work.')
                ->schema([Textarea::make('note')->rows(2)])
                ->action(function (Project $record, array $data): void {
                    if (! DomainStep::attempt(fn () => app(CloseProject::class)->handle($record, $data['note'] ?? null))) {
                        return;
                    }

                    Notification::make()->success()->title('Project Closed')->send();
                }),

            Action::make('cancel')
                ->label('Cancel / Reallocate')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn (?Project $r): bool => $r !== null && (auth()->user()?->can('manageLifecycle', $r) ?? false) && ! $r->status->isTerminal())
                ->schema([
                    Textarea::make('reason')
                        ->required()->rows(3)
                        ->helperText('E.g. hydrogeological survey did not recommend drilling.'),
                    Select::make('reallocated_to_project_id')
                        ->label('Reallocate Funds To')
                        // A closed or cancelled well cannot spend the money, so
                        // it is never offered as the destination.
                        ->options(fn (?Project $record): array => Project::query()
                            ->whereKeyNot($record?->getKey() ?? 0)
                            ->whereNotIn('status', ['closed', 'cancelled'])
                            ->orderByDesc('id')->limit(50)
                            ->pluck('project_id', 'id')->all())
                        ->searchable()
                        ->helperText('Optional. Leave empty if the funds are not being moved.'),
                ])
                ->action(function (Project $record, array $data): void {
                    $done = DomainStep::attempt(fn () => app(CancelProject::class)->handle(
                        project: $record,
                        reason: $data['reason'],
                        reallocatedTo: isset($data['reallocated_to_project_id'])
                            ? Project::find($data['reallocated_to_project_id']) : null,
                    ));

                    if (! $done) {
                        return;
                    }

                    Notification::make()->warning()->title('Project Cancelled')->send();
                }),
        ];
    }
}

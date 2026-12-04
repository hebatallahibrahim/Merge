<?php

declare(strict_types=1);

namespace App\Filament\Pages\Reports;

use App\Domain\Project\Models\Project;
use App\Domain\Report\Models\ReportPreset;
use App\Domain\Report\Models\ReportRun;
use App\Domain\Report\Support\WellReport;
use App\Enums\StaffPermission;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\ReportPresets\ReportPresetResource;
use App\Filament\Resources\ReportRuns\ReportRunResource;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Build a report on the wells, brought over from the Baitulmaal CRS
 * "New report" (25 November 2026): choose filters and columns, see the
 * wells, download them to Excel. A ready report asks for the filters it
 * names; a draft keeps a set-up to come back to. Every report run is
 * logged in the reports history.
 */
class NewReport extends Page implements HasSchemas, HasTable
{
    use InteractsWithSchemas;
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-chart-bar';

    protected static ?string $navigationLabel = 'New Report';

    protected static ?string $slug = 'reports/new';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.reports.new-report';

    /** The ready report or draft opened, if any. */
    public ?int $presetId = null;

    /** @var array<string, mixed> */
    public array $data = [];

    public bool $generated = false;

    /** @var array{title?: string, filters?: array<string, mixed>, columns?: list<string>} what the table shows */
    public array $applied = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->hasStaffPermission(StaffPermission::ViewReports) ?? false;
    }

    public function getTitle(): string
    {
        return $this->preset()?->name ?? 'New report';
    }

    public function mount(): void
    {
        // "Run again" from the history.
        $run = filled(request()->query('run'))
            ? ReportRunResource::getEloquentQuery()->find((int) request()->query('run'))
            : null;

        // A run of a ready report reopens that report, so its name and the
        // filters it asks for come back with it.
        $presetKey = $run?->report_preset_id ?? request()->query('preset');

        $preset = filled($presetKey)
            ? ReportPreset::query()->usableBy(auth()->user())->where('is_active', true)->find((int) $presetKey)
            : null;

        $this->presetId = $preset?->getKey();

        $columns = match (true) {
            $run !== null => $run->columns ?? [],
            $preset !== null && filled($preset->columns) => $preset->columns,
            $preset?->kind === ReportPreset::READY => array_keys(WellReport::columns()),
            default => WellReport::DEFAULT_COLUMNS,
        };

        $this->form->fill([
            'title' => $run?->title ?? $preset?->name,
            ...($run?->filters ?? $preset?->filters ?? []),
            ...$this->columnsToState($columns),
        ]);

        // "Run again" means run it, not just fill the form in.
        if ($run !== null) {
            $this->generate();
        }
    }

    public function preset(): ?ReportPreset
    {
        return $this->presetId ? ReportPreset::find($this->presetId) : null;
    }

    /**
     * The filters shown. A ready report shows only its own, and each must
     * be filled in (as in the CRS); otherwise all are shown, all optional.
     *
     * @return list<string>
     */
    private function visibleFilters(): array
    {
        $preset = $this->preset();

        return $preset?->kind === ReportPreset::READY && filled($preset->visible_filters)
            ? array_values(array_intersect(array_keys(WellReport::filters()), $preset->visible_filters))
            : array_keys(WellReport::filters());
    }

    private function filtersRequired(): bool
    {
        return $this->preset()?->kind === ReportPreset::READY && filled($this->preset()->visible_filters);
    }

    public function form(Schema $schema): Schema
    {
        $required = $this->filtersRequired();
        $fields = [];

        foreach ($this->visibleFilters() as $key) {
            $filter = WellReport::filters()[$key];

            $fields[] = $filter['options'] === null
                ? TextInput::make($key)->label($filter['label'])->required($required)
                : Select::make($key)->label($filter['label'])->options($filter['options'])->placeholder('All')->searchable()->required($required);
        }

        $tabs = [];

        foreach (WellReport::columnGroups() as $group => $columns) {
            $tabs[] = Tab::make($group)->schema([
                CheckboxList::make('columns_'.Str::slug($group, '_'))
                    ->hiddenLabel()
                    ->options(array_map(fn (array $c): string => $c['label'], $columns))
                    ->bulkToggleable()
                    ->columns(['default' => 2, 'md' => 3, 'xl' => 4]),
            ]);
        }

        return $schema
            ->statePath('data')
            ->components([
                Section::make('Core Data')
                    ->description($required ? 'This ready report needs every filter below.' : 'Leave a filter empty to include every well.')
                    ->columns(['default' => 1, 'md' => 2, 'xl' => 4])
                    ->schema([
                        TextInput::make('title')->label('Report Title')->placeholder('Wells report')->maxLength(150)->columnSpan(['md' => 2]),
                        ...$fields,
                    ]),
                Section::make('Columns')
                    ->description('Pick what the report shows. Excel gets the same columns in the same order.')
                    ->schema([Tabs::make('column_groups')->tabs($tabs)]),
            ]);
    }

    /**
     * @param  list<string>  $columns
     * @return array<string, list<string>>
     */
    private function columnsToState(array $columns): array
    {
        $state = [];

        foreach (WellReport::columnGroups() as $group => $groupColumns) {
            $state['columns_'.Str::slug($group, '_')] = array_values(array_intersect(array_keys($groupColumns), $columns));
        }

        return $state;
    }

    /** @return array{title: string, filters: array<string, mixed>, columns: list<string>} */
    private function chosen(array $state): array
    {
        $columns = [];

        foreach (WellReport::columnGroups() as $group => $groupColumns) {
            $columns = [...$columns, ...($state['columns_'.Str::slug($group, '_')] ?? [])];
        }

        $filters = array_filter(
            array_intersect_key($state, array_flip($this->visibleFilters())),
            fn ($v): bool => filled($v),
        );

        return [
            'title' => filled($state['title'] ?? null) ? (string) $state['title'] : ($this->preset()?->name ?? 'Wells report'),
            'filters' => $filters,
            'columns' => WellReport::validColumns($columns),
        ];
    }

    public function generate(): void
    {
        $chosen = $this->chosen($this->form->getState());

        if ($chosen['columns'] === []) {
            Notification::make()->title('Pick at least one column.')->warning()->send();

            return;
        }

        $this->applied = $chosen;
        $this->generated = true;
        $this->resetTable();

        ReportRun::create([
            'user_id' => auth()->id(),
            'report_preset_id' => $this->presetId,
            'title' => $chosen['title'],
            'filters' => $chosen['filters'],
            'columns' => $chosen['columns'],
            'results_count' => WellReport::query($chosen['filters'])->count(),
        ]);
    }

    public function table(Table $table): Table
    {
        $definitions = WellReport::columns();
        $columns = [];

        foreach ($this->applied['columns'] ?? [] as $key) {
            $column = TextColumn::make('report_'.$key)
                ->label($definitions[$key]['label'])
                ->state(fn (Project $record): mixed => $definitions[$key]['value']($record))
                ->placeholder('—');

            // Shown for reading; the Excel file keeps the plain values.
            $columns[] = match (true) {
                in_array($key, WellReport::MONEY_COLUMNS, true) => $column->numeric(decimalPlaces: 2),
                in_array($key, ['latitude', 'longitude'], true) => $column->numeric(decimalPlaces: 5),
                // An ID broken over four lines is hard to read or copy.
                $key === 'project_id' => $column,
                default => $column->wrap(),
            };
        }

        return $table
            ->query(fn () => $this->generated
                ? WellReport::query($this->applied['filters'] ?? [])
                : Project::query()->whereRaw('1 = 0'))
            ->columns($columns === [] ? [TextColumn::make('project_id')] : $columns)
            ->heading($this->applied['title'] ?? null)
            ->description(fn (): string => 'Wells found: '.number_format($this->getTableRecords()->total()))
            ->recordUrl(fn (Project $record): string => ProjectResource::getUrl('view', ['record' => $record]), shouldOpenInNewTab: true)
            ->defaultSort('id')
            ->paginated([10, 25, 50, 100]);
    }

    protected function getHeaderActions(): array
    {
        $presets = ReportPreset::query()->usableBy(auth()->user())->where('is_active', true)->orderBy('name')->get();

        $open = fn (ReportPreset $p): Action => Action::make('open_'.$p->getKey())
            ->label($p->name)
            ->icon($p->kind === ReportPreset::DRAFT ? 'heroicon-o-pencil-square' : 'heroicon-o-document-text')
            ->url(self::getUrl(['preset' => $p->getKey()]));

        // Custom report, then the ready reports, then this person's drafts,
        // each block divided from the next.
        $blocks = array_filter([
            [Action::make('custom')->label('Custom Report')->icon('heroicon-o-adjustments-horizontal')->url(self::getUrl())],
            $presets->where('kind', ReportPreset::READY)->map($open)->values()->all(),
            $presets->where('kind', ReportPreset::DRAFT)->where('user_id', auth()->id())->map($open)->values()->all(),
        ]);

        return [
            ActionGroup::make(array_map(fn (array $actions): ActionGroup => ActionGroup::make($actions)->dropdown(false), array_values($blocks)))
                ->label('Generate New')
                ->icon('heroicon-o-document-plus')
                // Opens rightwards: it is the first button, by the side menu.
                ->dropdownPlacement('bottom-start')
                ->button(),

            Action::make('saveDraft')
                ->label('Save as Draft')
                ->icon('heroicon-o-pencil-square')
                ->modalHeading('Save as Draft')
                ->modalDescription('Keeps these filters and columns for you to come back to from "Generate New".')
                ->fillForm(fn (): array => ['name' => $this->ownDraft()?->name ?? ($this->data['title'] ?? null)])
                ->schema([TextInput::make('name')->label('Draft Name')->required()->maxLength(150)])
                ->action(function (array $data): void {
                    $chosen = $this->chosen($this->data);
                    $draft = $this->ownDraft() ?? new ReportPreset(['kind' => ReportPreset::DRAFT]);

                    $draft->fill([
                        'name' => $data['name'],
                        'filters' => ['title' => $chosen['title'], ...$chosen['filters']],
                        'columns' => $chosen['columns'],
                    ])->save();

                    $this->presetId = $draft->getKey();

                    Notification::make()->title('Draft saved.')->success()->send();
                }),

            Action::make('delete')
                ->label('Delete')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->visible(fn (): bool => $this->preset()?->canBeChangedBy(auth()->user()) ?? false)
                ->requiresConfirmation()
                ->modalHeading(fn (): string => 'Delete "'.$this->preset()?->name.'"?')
                ->modalDescription('The reports already run stay in the history.')
                ->action(function (): void {
                    $this->preset()?->delete();

                    Notification::make()->title('Deleted.')->success()->send();

                    $this->redirect(self::getUrl());
                }),

            Action::make('history')
                ->label('Reports History')
                ->icon('heroicon-o-clock')
                ->url(ReportRunResource::getUrl()),

            Action::make('readyReports')
                ->label('Ready Reports')
                ->icon('heroicon-o-rectangle-stack')
                ->url(ReportPresetResource::getUrl()),

            Action::make('export')
                ->label('Export to Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->disabled(fn (): bool => ! $this->generated)
                ->tooltip(fn (): ?string => $this->generated ? null : 'Generate the report first.')
                ->action(fn (): StreamedResponse => WellReport::download(
                    $this->applied['title'] ?? 'Wells report',
                    $this->applied['filters'] ?? [],
                    $this->applied['columns'] ?? [],
                )),
        ];
    }

    /** The open draft, when it is this person's own. */
    private function ownDraft(): ?ReportPreset
    {
        $preset = $this->preset();

        return $preset?->kind === ReportPreset::DRAFT && (int) $preset->user_id === (int) auth()->id() ? $preset : null;
    }
}

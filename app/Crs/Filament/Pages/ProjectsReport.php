<?php

namespace App\Crs\Filament\Pages;

use App\Crs\Enums\ProjectStatus;
use App\Crs\Filament\Support\ActionBars\Presets\PageLinkAction;
use App\Crs\Filament\Support\Pages\Concerns\HasPageChrome;
use App\Crs\Filament\Support\Pages\Concerns\RendersWindowCards;
use App\Crs\Exports\ProgramReportWorkbook;
use App\Crs\Filament\Resources\ProjectResource;
use App\Crs\Filament\Resources\ReportHistories\ReportHistoryResource;
use App\Crs\Filament\Resources\SavedReportTypes\SavedReportTypeResource;
use App\Crs\Filament\Traits\HasCustomBreadcrumbs;
use App\Crs\Helpers\CountryHelper;
use App\Crs\Models\Category;
use App\Crs\Models\DonationCategory;
use App\Crs\Models\Project;
use App\Crs\Models\ReportHistory;
use App\Crs\Models\SavedReportType;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use UnitEnum;

class ProjectsReport extends Page implements HasTable
{
    use HasPageChrome;
    use HasCustomBreadcrumbs;
    use InteractsWithTable;
    use RendersWindowCards;

    public function getBreadcrumb(): ?string
    {
        return 'New Report';
    }

    // protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-chart-bar';
    // protected static BackedEnum|string|null $activeNavigationIcon = 'heroicon-s-chart-bar';
    public static bool $formActionsAreSticky = true;
    protected static string|UnitEnum|null $navigationGroup = 'MAIN';
    protected string $view = 'crs.filament.pages.project-report';
    protected static ?string $navigationLabel = 'Reports';

    protected static ?int $navigationSort = 3;
    protected static bool $shouldRegisterNavigation = true;

    // Active Tab tracking ("general" or saved_report_type code)
    public string $activeReportType = 'general';

    // Cached active report model to prevent N+1 queries during filter visibility checks
    protected ?SavedReportType $cachedActiveReportModel = null;

    public array $hiddenProjectIds = [];

    public ?string $report_title = null;
    public ?string $country = null;

    public ?string $project_code = null;
    public ?string $year = null;
    public ?string $donate_type = null;
    public ?int $category_id = null;
    public ?int $sub_category_id = null;
    public ?string $region = null;
    public ?string $office = null;
    public ?string $status = null;
    public ?string $project_type = null;
    public ?string $donation_for = null;
    public ?int $donation_category_id = null;

    public array $goals = [];
    public array $beneficiaryTypes = [];

    public bool $showResults = false;

    public array $selected_basic_columns = [
        'project_code',
        'sub_code',
        'title',
        'start_date',
        'end_date',
        'country',
        'donate_type',
        'status',
    ];

    public array $selected_tracking_columns = [];
    public array $selected_inkind_columns = [];
    public array $selected_financial_columns = [];
    public array $selected_classification_columns = [];
    public array $selected_impact_columns = [];
    public array $selected_documentation_columns = [];

    // Capture ?history_id=... from the URL
    #[Url(as: 'history_id')]
    public ?int $historyId = null;
    public array $selectedColumns = [];

    protected ?string $heading = 'Get Your Report Insights';

    public function getSubheading(): string|\Illuminate\Contracts\Support\Htmlable|null
    {
        return 'Based on this data';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('View:ProjectsReport') ?? false;
    }

    public static function getNavigationItems(): array
    {
        return [
            NavigationItem::make('Reports')
                ->group('MAIN')
                ->icon('heroicon-o-document-plus')
                ->activeIcon('heroicon-s-document-plus')
                ->isActiveWhen(fn(): bool => request()->routeIs(static::getRouteName()))
                ->sort(2)
                ->url(static::getUrl()),

            NavigationItem::make('New Report')
                ->group(static::getNavigationGroup())
                ->parentItem('Reports')
                ->isActiveWhen(fn(): bool => request()->routeIs(static::getRouteName()))
                ->sort(1)
                ->url(static::getUrl()),

            NavigationItem::make('Ready Reports')
                ->group(static::getNavigationGroup())
                ->parentItem('Reports')
                ->isActiveWhen(fn(): bool => request()->routeIs(SavedReportTypeResource::getRouteBaseName() . '.*'))
                ->sort(2)
                ->url(SavedReportTypeResource::getUrl()),

            NavigationItem::make('Reports History')
                ->group(static::getNavigationGroup())
                ->parentItem('Reports')
                ->isActiveWhen(fn(): bool => request()->routeIs(ReportHistoryResource::getRouteBaseName() . '.*'))
                ->sort(3)
                ->url(ReportHistoryResource::getUrl())
                ->visible(fn(): bool => ReportHistoryResource::canAccess()),
        ];
    }

    public function mount()
    {
        if ($this->historyId) {
            $history = ReportHistory::find($this->historyId);

            if ($history && $history->user_id === auth()->id()) {
                $filters = $history->filters ?? [];

                // 1. Assign filters to component public properties so getFilteredQuery() works
                $this->project_code = $filters['project_code'] ?? null;
                $this->country = $filters['country'] ?? null;
                $this->year = isset($filters['year']) ? (string) $filters['year'] : null;
                $this->donate_type = $filters['donate_type'] ?? null;
                $this->category_id = $filters['category_id'] ?? null;
                $this->sub_category_id = $filters['sub_category_id'] ?? null;
                $this->office = $filters['office'] ?? null;
                $this->status = $filters['status'] ?? null;
                if ($this->status === 'hold_blocked') {
                    $this->status = ProjectStatus::PostHandoverFollowUp->value;
                }
                $this->project_type = $filters['project_type'] ?? null;
                $this->donation_for = $filters['donation_for'] ?? null;
                $this->donation_category_id = $filters['donation_category_id'] ?? null;
                $this->report_title = $history->title;

                // Fill the form fields
                $this->form->fill($filters);

                // 2. Distribute flat saved columns into the 7 category checkbox arrays
                $savedColumns = $history->selected_columns ?? [];

                $this->selected_basic_columns = array_values(array_intersect($savedColumns, array_keys($this->getBasicColumnsOptions())));
                $this->selected_tracking_columns = array_values(array_intersect($savedColumns, array_keys($this->getTrackingColumnsOptions())));
                $this->selected_inkind_columns = array_values(array_intersect($savedColumns, array_keys($this->getInkindColumnsOptions())));
                $this->selected_financial_columns = array_values(array_intersect($savedColumns, array_keys($this->getFinancialColumnsOptions())));
                $this->selected_classification_columns = array_values(array_intersect($savedColumns, array_keys($this->getClassificationColumnsOptions())));
                $this->selected_impact_columns = array_values(array_intersect($savedColumns, array_keys($this->getImpactColumnsOptions())));
                $this->selected_documentation_columns = array_values(array_intersect($savedColumns, array_keys($this->getDocumentationColumnsOptions())));

                Notification::make()
                    ->title("Loaded Report: {$history->title}")
                    ->info()
                    ->send();

                return; // Skip query string fallback when editing history
            }
        }

        $string = fn(string $key): ?string => is_string($v = request()->query($key)) && $v !== '' ? $v : null;
        $int = fn(string $key): ?int => is_string($v = request()->query($key)) && ctype_digit($v) ? (int) $v : null;

        $this->project_code = $string('project_code');
        $this->country = $string('country');
        $this->year = $int('year') ? (string) $int('year') : null;
        $this->category_id = $int('category_id');
        $this->sub_category_id = $int('sub_category_id');
        $this->donate_type = $string('donate_type');

        $type = $string('type');
        if (
            $type && (
                $type === 'general' ||
                SavedReportType::query()
                    ->where('code', $type)
                    ->where('is_active', true)
                    ->selectableBy(auth()->user())
                    ->exists()
            )
        ) {
            $this->activeReportType = $type;
        }
    }

    protected function getActiveReportTypeModel(): ?SavedReportType
    {
        if ($this->activeReportType === 'general') {
            return null;
        }

        if ($this->cachedActiveReportModel?->code !== $this->activeReportType) {
            $this->cachedActiveReportModel = SavedReportType::query()
                ->where('is_active', true)
                ->where('code', $this->activeReportType)
                ->selectableBy(auth()->user())
                ->first();
        }

        return $this->cachedActiveReportModel;
    }

    public function isFilterVisible(string $fieldKey, string $typeCode): bool
    {
        if ($typeCode === 'general') {
            return true;
        }

        $typeModel = $this->getActiveReportTypeModel();

        if (!$typeModel) {
            return true;
        }

        return in_array($fieldKey, $typeModel->visible_filters ?? []);
    }

    public function switchReportType(string $typeCode): void
    {
        $this->resetValidation();
        $this->activeReportType = $typeCode;
        $this->showResults = false;

        // List of all filter/input properties
        $fields = [
            'report_title',
            'project_code',
            'country',
            'year',
            'donate_type',
            'category_id',
            'sub_category_id',
            'region',
            'office',
            'status',
            'project_type',
            'donation_for',
            'donation_category_id',
        ];

        if ($typeCode === 'general') {
            // Clear ALL filters completely when switching back to Customize Report
            foreach ($fields as $field) {
                $this->$field = null;
            }
            $this->resetColumnsToDefault();
        } else {
            // For saved report types, clear only the fields not permitted by that report
            $typeModel = $this->getActiveReportTypeModel();
            $allowed = $typeModel?->visible_filters ?? [];

            foreach ($fields as $field) {
                if (!in_array($field, $allowed)) {
                    $this->$field = null;
                }
            }

            $this->selectAllColumns();
        }
    }

    public function selectAllColumns(): void
    {
        $this->selected_basic_columns = array_keys($this->getBasicColumnsOptions());
        $this->selected_tracking_columns = array_keys($this->getTrackingColumnsOptions());
        $this->selected_inkind_columns = array_keys($this->getInkindColumnsOptions());
        $this->selected_financial_columns = array_keys($this->getFinancialColumnsOptions());
        $this->selected_classification_columns = array_keys($this->getClassificationColumnsOptions());
        $this->selected_impact_columns = array_keys($this->getImpactColumnsOptions());
        $this->selected_documentation_columns = array_keys($this->getDocumentationColumnsOptions());
    }

    public function clearAllColumns(): void
    {
        $this->selected_basic_columns = [];
        $this->selected_tracking_columns = [];
        $this->selected_inkind_columns = [];
        $this->selected_financial_columns = [];
        $this->selected_classification_columns = [];
        $this->selected_impact_columns = [];
        $this->selected_documentation_columns = [];
    }

    public function resetColumnsToDefault(): void
    {
        $this->selected_basic_columns = [
            'project_code',
            'sub_code',
            'title',
            'start_date',
            'end_date',
            'country',
            'donate_type',
            'status',
        ];
        $this->selected_tracking_columns = [];
        $this->selected_inkind_columns = [];
        $this->selected_financial_columns = [];
        $this->selected_classification_columns = [];
        $this->selected_impact_columns = [];
        $this->selected_documentation_columns = [];
    }

    public function show()
    {
        if ($this->activeReportType !== 'general') {
            $typeModel = $this->getActiveReportTypeModel();
            $visibleFilters = $typeModel?->visible_filters ?? [];

            $rules = [];
            foreach ($visibleFilters as $filterKey) {
                $rules[$filterKey] = ['required'];
            }

            if (!empty($rules)) {
                $this->validate($rules);
            }
        }

        if (empty($this->getSelectedColumns())) {
            Notification::make()
                ->title('No Columns Selected')
                ->body('Please select at least one column to generate the report.')
                ->warning()
                ->send();

            return;
        }

        // Check the 4-window limit
        if (count($this->openReportWindows) >= 4) {
            Notification::make()
                ->title('Maximum Windows Reached')
                ->body('You can open a maximum of 4 report windows at the same time. Please close one to open a new one.')
                ->warning()
                ->send();

            return;
        }

        $reportTitle = $this->report_title ?: (
            $this->activeReportType === 'general'
            ? 'Customized Report'
            : (function ($type) {
                $base = Str::title(str_replace(['-', '_'], ' ', $type));
                return Str::endsWith(strtolower($base), ' report')
                    ? $base
                    : $base . ' Report';
            })($this->activeReportType)
        );

        // Save history record as before
        ReportHistory::create([
            'user_id' => auth()->id(),
            'title' => $reportTitle,
            'filters' => array_filter([
                'project_code' => $this->project_code,
                'country' => $this->country,
                'year' => $this->year,
                'donate_type' => $this->donate_type,
                'category_id' => $this->category_id,
                'office' => $this->office,
                'status' => $this->status,
                'project_type' => $this->project_type,
                'donation_category_id' => $this->donation_category_id,
            ]),
            'selected_columns' => $this->getSelectedColumns(),
            'results_count' => $this->getFilteredQuery()->count(),
        ]);

        // Generate a unique window ID and push snapshot into open windows state
        $windowId = 'win-' . Str::random(8);

        $this->openReportWindows[$windowId] = [
            'id' => $windowId,
            'title' => $reportTitle,
            'filters' => [
                'project_code' => $this->project_code,
                'country' => $this->country,
                'year' => $this->year,
                'donate_type' => $this->donate_type,
                'category_id' => $this->category_id,
                'sub_category_id' => $this->sub_category_id,
                'office' => $this->office,
                'status' => $this->status,
                'project_type' => $this->project_type,
                'donation_category_id' => $this->donation_category_id,
            ],
            'selected_columns' => $this->getSelectedColumns(),
        ];

        $this->renderWindowCards();

        // Notification::make()
        //     ->title('Report window opened successfully')
        //     ->success()
        //     ->send();
    }

    protected function getCoreDataSection(string $typeCode): Section
    {
        return Section::make('Core Data')
            ->collapsible()
            ->schema([
                TextInput::make('project_code')
                    ->label('Project Code')
                    ->placeholder('Ex. P-IH-HCR-2014-00032')
                    ->visible(fn() => $this->isFilterVisible('project_code', $typeCode))
                    ->required(fn() => $this->activeReportType !== 'general')
                    ->markOptional(fn() => $this->activeReportType === 'general'),

                TextInput::make('report_title')
                    ->placeholder('Ex. Jordan Office Summary')
                    ->visible(fn() => $this->isFilterVisible('report_title', $typeCode))
                    ->required(fn() => $this->activeReportType !== 'general')
                    ->markOptional(fn() => $this->activeReportType === 'general'),

                Select::make('year')
                    ->label('Year')
                    ->options($this->getYearsOptions())
                    ->visible(fn() => $this->isFilterVisible('year', $typeCode))
                    ->searchable()
                    ->required(fn() => $this->activeReportType !== 'general')
                    ->markOptional(fn() => $this->activeReportType === 'general'),

                Select::make('country')
                    ->options(CountryHelper::country())
                    ->visible(fn() => $this->isFilterVisible('country', $typeCode))
                    ->searchable()
                    ->required(fn() => $this->activeReportType !== 'general')
                    ->markOptional(fn() => $this->activeReportType === 'general'),

                Select::make('donate_type')
                    ->options([
                        'Cash' => 'Cash',
                        'In_kind' => 'In-kind',
                    ])
                    ->visible(fn() => $this->isFilterVisible('donate_type', $typeCode))
                    ->searchable()
                    ->required(fn() => $this->activeReportType !== 'general')
                    ->markOptional(fn() => $this->activeReportType === 'general'),

                Select::make('category_id')
                    ->label('Main category')
                    ->options($this->getCategories())
                    ->visible(fn() => $this->isFilterVisible('category_id', $typeCode))
                    ->searchable()
                    ->required(fn() => $this->activeReportType !== 'general')
                    ->markOptional(fn() => $this->activeReportType === 'general'),

                Select::make('office')
                    ->options([
                        'Head_office' => 'Head office',
                        'hub_lnternational' => 'International hub',
                        'Turkey_office' => 'Turkey Office',
                        'Kenya_office' => 'Kenya Office',
                        'Somalia_office' => 'Somalia Office',
                        'Pakistan_office' => 'Pakistan Office',
                        'Jordan_office' => 'Jordan Office',
                        'Lebanon_office' => 'Lebanon Office',
                        'palestine_office' => 'Palestine Office',
                    ])
                    ->visible(fn() => $this->isFilterVisible('office', $typeCode))
                    ->searchable()
                    ->required(fn() => $this->activeReportType !== 'general')
                    ->markOptional(fn() => $this->activeReportType === 'general'),

                Select::make('status')
                    ->label('Phase')
                    ->options(ProjectStatus::selectableOptions())
                    ->enum(ProjectStatus::class)
                    ->visible(fn() => $this->isFilterVisible('status', $typeCode))
                    ->searchable()
                    ->required(fn() => $this->activeReportType !== 'general')
                    ->markOptional(fn() => $this->activeReportType === 'general'),

                Select::make('project_type')
                    ->label('Project Type')
                    ->options([
                        'planned' => 'Planned',
                        'Emergency' => 'Emergency',
                    ])
                    ->visible(fn() => $this->isFilterVisible('project_type', $typeCode))
                    ->searchable()
                    ->required(fn() => $this->activeReportType !== 'general')
                    ->markOptional(fn() => $this->activeReportType === 'general'),

                Select::make('donation_category_id')
                    ->label('Donation Category')
                    ->options(DonationCategory::whereNull('main_category_id')->pluck('name', 'id'))
                    ->visible(fn() => $this->isFilterVisible('donation_category_id', $typeCode))
                    ->searchable()
                    ->required(fn() => $this->activeReportType !== 'general')
                    ->markOptional(fn() => $this->activeReportType === 'general'),
            ])->columns(2);
    }

    public function getFooter(): View|null
    {
        return view('crs.filament.resources.reports.buttons-style');
    }

    public function form(Schema $schema): Schema
    {
        $savedTypes = cache()->remember('active_saved_report_types_' . auth()->id(), 60, function () {
            return SavedReportType::query()
                ->where('is_active', true)
                ->selectableBy(auth()->user())
                ->get();
        });

        $generalSavedTypes = $savedTypes->filter(fn(SavedReportType $type) => (bool) $type->is_global);
        $mySavedTypes = $savedTypes->reject(fn(SavedReportType $type) => (bool) $type->is_global);

        $generalOptions = ['general' => 'Customize Report'];
        $generalIcons = ['general' => 'heroicon-o-document-chart-bar'];
        foreach ($generalSavedTypes as $type) {
            $generalOptions[$type->code] = $type->name;
            $generalIcons[$type->code] = 'heroicon-o-globe-alt';
        }

        $myOptions = [];
        $myIcons = [];
        foreach ($mySavedTypes as $type) {
            $myOptions[$type->code] = $type->name;
            $myIcons[$type->code] = 'heroicon-o-bookmark-square';
        }

        return $schema
            ->schema([
                Tabs::make('ReportSourceTabs')
                    // ->contained(false)
                    ->tabs([
                        Tab::make('General')
                            ->icon('heroicon-o-globe-alt')
                            ->badge(count($generalOptions))
                            ->schema([
                                ToggleButtons::make('activeReportType')
                                    ->hiddenLabel()
                                    ->options($generalOptions)
                                    ->icons($generalIcons)
                                    ->default('general')
                                    ->inline()
                                    ->colors(array_fill_keys(array_keys($generalOptions), 'warning'))
                                    ->live()
                                    ->afterStateUpdated(fn(?string $state) => $this->switchReportType($state ?? 'general'))
                                    ->extraAttributes(['class' => 'custom-report-toggle crt-card']),
                            ]),

                        Tab::make('My Reports')
                            ->icon('heroicon-o-user')
                            ->badge(count($myOptions))
                            ->visible(fn() => !empty($myOptions))
                            ->schema([
                                ToggleButtons::make('activeReportType')
                                    ->hiddenLabel()
                                    ->options($myOptions)
                                    ->icons($myIcons)
                                    ->inline()
                                    ->colors(array_fill_keys(array_keys($myOptions), 'primary'))
                                    ->live()
                                    ->afterStateUpdated(fn(?string $state) => $this->switchReportType($state ?? 'general'))
                                    ->extraAttributes(['class' => 'custom-report-toggle crt-card']),
                            ]),
                    ]),

                $this->getCoreDataSection($this->activeReportType),

                Section::make('Project Data')
                    ->description('Columns To Display in Report')
                    ->collapsible()
                    ->schema([
                        Actions::make([
                            Action::make('selectAllColumns')
                                ->label('Select All')
                                ->icon('heroicon-o-check-circle')
                                ->size('sm')
                                ->action('selectAllColumns'),

                            Action::make('clearAllColumns')
                                ->label('Clear All')
                                ->icon('heroicon-o-x-circle')
                                ->color('danger')
                                ->size('sm')
                                ->action('clearAllColumns'),
                        ])->columnSpanFull(),

                        Tabs::make('Column Categories')
                            ->contained(false)
                            ->extraAttributes(['class' => 'custom-report-tabs'])
                            ->tabs([
                                Tab::make('Basic Info')
                                    ->schema([
                                        CheckboxList::make('selected_basic_columns')
                                            ->hiddenLabel()
                                            ->options($this->getBasicColumnsOptions())
                                            ->columns(4)
                                            ->bulkToggleable(),
                                    ]),

                                Tab::make('Compliance & Tracking')
                                    ->schema([
                                        CheckboxList::make('selected_tracking_columns')
                                            ->hiddenLabel()
                                            ->options($this->getTrackingColumnsOptions())
                                            ->columns(4)
                                            ->bulkToggleable(),
                                    ]),

                                Tab::make('In-Kind')
                                    ->schema([
                                        CheckboxList::make('selected_inkind_columns')
                                            ->hiddenLabel()
                                            ->options($this->getInkindColumnsOptions())
                                            ->columns(4)
                                            ->bulkToggleable(),
                                    ]),

                                Tab::make('Financial')
                                    ->schema([
                                        CheckboxList::make('selected_financial_columns')
                                            ->hiddenLabel()
                                            ->options($this->getFinancialColumnsOptions())
                                            ->columns(4)
                                            ->bulkToggleable(),
                                    ]),

                                Tab::make('Classification')
                                    ->schema([
                                        CheckboxList::make('selected_classification_columns')
                                            ->hiddenLabel()
                                            ->options($this->getClassificationColumnsOptions())
                                            ->columns(4)
                                            ->bulkToggleable(),
                                    ]),

                                Tab::make('Impact')
                                    ->schema([
                                        CheckboxList::make('selected_impact_columns')
                                            ->hiddenLabel()
                                            ->options($this->getImpactColumnsOptions())
                                            ->columns(4)
                                            ->bulkToggleable(),
                                    ]),

                                Tab::make('Documentation')
                                    ->schema([
                                        CheckboxList::make('selected_documentation_columns')
                                            ->hiddenLabel()
                                            ->options($this->getDocumentationColumnsOptions())
                                            ->columns(4)
                                            ->bulkToggleable(),
                                    ]),
                            ])
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn($query) => $query->orderByRaw('start_date IS NULL ASC, start_date ASC'))
            ->heading($this->report_title ?: 'All Reports')
            ->recordUrl(fn($record) => ProjectResource::getUrl('edit', ['record' => $record]))
            ->openRecordUrlInNewTab()
            ->description(fn() => 'Total Reports: ' . $this->getFilteredQuery()->count())
            ->query($this->getFilteredQuery())
            ->columns($this->getDynamicColumns())
            ->actions([
                ViewAction::make()
                    ->size('xs')
                    ->extraAttributes([
                        'class' => 'hidden',
                    ])
                    ->modalHeading('Project Data')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->modalWidth('6xl')
                    ->stickyModalHeader()
                    ->stickyModalFooter()
                    ->slideOver()
                    ->color('gray'),

                Action::make('hide')
                    ->label('Hide')
                    ->icon('heroicon-o-eye')
                    ->extraAttributes([
                        'class' => 'inline-flex items-center justify-center font-semibold px-2 py-1.5 rounded-md bg-gray-500/10 text-gray-700 cursor-pointer transition-all duration-200 ease-in-out hover:scale-105 hover:shadow-sm hover:bg-gray-500/20 active:scale-95',
                    ])
                    ->size('xs')
                    ->visible(fn(): bool => auth()->user()?->can('Hide:Report') ?? false)
                    ->action(function ($record) {
                        $this->hiddenProjectIds[] = $record->id;
                        $this->resetTable();
                        Notification::make()
                            ->title('Report row hidden')
                            ->success()
                            ->duration(2000)
                            ->send();
                    }),

                Action::make('edit')
                    ->label('Edit')
                    ->icon('heroicon-o-pencil-square')
                    ->color('warning')
                    ->extraAttributes([
                        'class' => 'inline-flex items-center justify-center font-semibold px-2 py-1.5 rounded-md bg-amber-500/10 text-amber-700 cursor-pointer transition-all duration-200 ease-in-out hover:scale-105 hover:shadow-sm active:scale-95',
                    ])
                    ->size('xs')
                    ->url(fn($record) => ProjectResource::getUrl('edit', ['record' => $record]))
                    ->visible(fn($record): bool => auth()->user()?->can('update', $record) ?? false)
                    ->openUrlInNewTab(),
            ])
            ->bulkActions([
                BulkAction::make('hideSelected')
                    ->label('Hide Selected')
                    ->icon('heroicon-o-eye-slash')
                    ->color('gray')
                    ->action(function (Collection $records) {
                        $this->hiddenProjectIds = array_values(array_unique([
                            ...$this->hiddenProjectIds,
                            ...$records->modelKeys(),
                        ]));
                        $this->resetTable();
                        Notification::make()
                            ->title("{$records->count()} rows hidden")
                            ->success()
                            ->duration(2000)
                            ->send();
                    })
                    ->deselectRecordsAfterCompletion()
            ])
            ->deferLoading();
    }

    protected function getFilteredQuery(): Builder
    {
        $query = Project::query()
            ->where(fn(Builder $q) => $q->where('crs_projects.status', '!=', ProjectStatus::Draft)->orWhereNull('crs_projects.status'));

        if (!empty($this->hiddenProjectIds)) {
            $query->whereNotIn('crs_projects.id', $this->hiddenProjectIds);
        }

        if ($this->project_code) {
            $query->where('project_code', $this->project_code);
        }

        if ($this->country) {
            $query->where('country', $this->country);
        }

        if ($this->year) {
            if (is_numeric($this->year)) {
                $year = (int) $this->year;
                $query->where('start_date', '>=', sprintf('%04d-01-01', $year))
                    ->where('start_date', '<', sprintf('%04d-01-01', $year + 1));
            } else {
                $query->whereYear('start_date', $this->year);
            }
        }

        if ($this->donate_type) {
            $query->where('donate_type', $this->donate_type);
        }

        if ($this->category_id) {
            $query->where('crs_projects.category_id', $this->category_id);
        }

        if ($this->sub_category_id) {
            $query->where('crs_projects.sub_category_id', $this->sub_category_id);
        }

        if ($this->office) {
            $query->where('office', $this->office);
        }

        if ($this->status) {
            $query->where('status', $this->status);
        }

        if ($this->project_type) {
            $query->where('project_type', $this->project_type);
        }

        if ($this->donation_category_id) {
            $query->where('donation_category_id', $this->donation_category_id);
        }

        return $query;
    }

    public function getYearsOptions(): array
    {
        $years = range(now()->year + 1, 2015);
        return array_combine($years, $years);
    }

    protected function getBasicColumnsOptions(): array
    {
        return [
            'project_code' => 'Project Code',
            'sub_code' => 'Submittable code',
            'title' => 'Project Name',
            'start_date' => 'Start Date',
            'end_date' => 'End Date',
            'country' => 'Country',
            'donate_type' => 'Donate Type',
            'office' => 'Office',
            'region' => 'Region',
            'state' => 'State',
            'city_new' => 'Cities',
            'partner' => 'Partner',
            'description' => 'Description',
            'expected_households' => 'Expected Households',
            'expected_individuals' => 'Expected Individuals',
        ];
    }

    protected function getTrackingColumnsOptions(): array
    {
        return [
            'proposal' => 'Proposal',
            'mou_fa' => 'Signed MOU or FA',
            'report' => 'Completion Report',
            'interim_report' => 'Interim Report',
            'objection' => 'Objection',
            'objection_reason' => 'Objection Reason',
            'interim_report_due_date' => 'Interim Report Due Date',
            'completion_report_due_date' => 'Completion Report Due Date',
            'status' => 'Phase',
            'sub_phase' => 'Sub-phase',
            'why_pendding' => 'Reason',
        ];
    }

    protected function getInkindColumnsOptions(): array
    {
        return [
            'donner_name' => 'Donor Name',
            'destination' => 'Destination',
            'container_order_num' => 'Container Order Num',
            'donation_description' => 'Donation Description',
            'shipping' => 'Shipping',
            'handling' => 'Handling',
            'tracking_number' => 'Tracking Number',
            'valuation' => 'Valuation',
            'distribution_cost' => 'Distribution Cost',
            'bill_of_lading' => 'Bill Of Lading',
            'tracking_link' => 'Tracking Link',
            'valuation_link' => 'Valuation Link',
            'delivery_confirmation' => 'Delivery Confirmation',
        ];
    }

    protected function getFinancialColumnsOptions(): array
    {
        return [
            'donor_cost' => 'Donor Cost',
            'award_amount' => 'Award Amount',
            'cost_per_unit' => 'Cost Per Unit',
        ];
    }

    protected function getClassificationColumnsOptions(): array
    {
        return [
            'category_id' => 'Main Category',
            'sub_category_id' => 'Sub Category',
            'child_category_id' => 'Child Category',
            'project_type' => 'Project Type',
            'program_duration' => 'Project Duration',
            'program_for' => 'Project For',
            'donation_category_id' => 'Donation Category',
            'donation_sub_category_id' => 'Donation Sub Category',
            'donation_child_category_id' => 'Donation Child Category',
            'goals' => 'SDG Goals',
            'beneficiaryTypes' => 'Beneficiary Types',
            'sustainability' => 'Sustainability',
        ];
    }

    protected function getImpactColumnsOptions(): array
    {
        return [
            'families_households' => 'Families Households',
            'individuals' => 'Individuals',
            'boys' => 'Boys',
            'girls' => 'Girls',
            'total_children' => 'Total Children',
            'adult_male' => 'Adult Male',
            'adult_female' => 'Adult Female',
            'total_adults' => 'Total Adults',
            'elderly_male' => 'Elderly Male',
            'elderly_female' => 'Elderly Female',
            'total_elderly' => 'Total Elderly',
            'disabled_male' => 'PWSN Male',
            'disabled_female' => 'PWSN Female',
            'total_disabled' => 'Total PWSN',

            'meat_protein' => 'Meat Protein',
            'food_parcel' => 'Food Parcel',
            'calories' => 'Calories',
            'meals' => 'Meals',

            'wells' => 'Wells',
            'water_truck' => 'Water Truck',
            'water_bottles' => 'Water Bottles',
            'liters' => 'Liters',
            'consultations' => 'Consultations',
            'surgeries' => 'Surgeries',
            'trainees' => 'Trainees',
            'shelter' => 'Shelter',
            'mothers_and_newborns' => 'Mothers & Newborns',
            'shelter_displaced' => 'IDPs & Refugees',
            'orphans' => 'Orphans',
            'animals' => 'Animals',
            'masjid' => 'Masjid',
            'total_beneficiaries' => 'Total Beneficiaries',
        ];
    }

    protected function getDocumentationColumnsOptions(): array
    {
        return [
            'documents_link' => 'Documents Link',
            'media_link' => 'Media Link',
            'air_link' => 'Air Link',
            'program_report_link' => 'Project Report (By D&R Unit)',
            'notes' => 'Notes',
        ];
    }

    protected function getSelectedColumns(): array
    {
        return array_merge(
            $this->selected_basic_columns ?? [],
            $this->selected_tracking_columns ?? [],
            $this->selected_inkind_columns ?? [],
            $this->selected_financial_columns ?? [],
            $this->selected_classification_columns ?? [],
            $this->selected_impact_columns ?? [],
            $this->selected_documentation_columns ?? [],
        );
    }

    public function getCategories(): array
    {
        return Category::whereNull('main_category_id')->pluck('name', 'id')->toArray();
    }

    protected function getDynamicColumns(): array
    {
        static $subCategoriesCache = null;
        if ($subCategoriesCache === null) {
            $subCategoriesCache = Category::whereNotNull('main_category_id')->pluck('name', 'id')->toArray();
        }

        $allPossibleColumns = [
            'project_code' => TextColumn::make('project_code')
                ->label('Project Code')
                ->placeholder('—')
                ->searchable()
                ->size('xs')
                ->fontFamily('mono')
                ->extraAttributes(fn($record): array => filled($record?->project_code) ? [
                    'title' => 'Double-click to copy',
                    'class' => 'cursor-copy whitespace-nowrap',
                    'x-on:dblclick.prevent.stop' => 'navigator.clipboard.writeText(' . \Illuminate\Support\Js::from($record->project_code) . "); \$tooltip('Copied', { timeout: 1500 })",
                ] : []),

            'sub_code' => TextColumn::make('sub_code')
                ->label('Submittable code')
                ->placeholder('—')
                ->searchable()
                ->size('xs')
                ->alignCenter(),

            'title' => TextColumn::make('title')
                ->label('Project Name')
                ->limit(18)
                ->size('xs')
                ->placeholder('—')
                ->searchable()
                ->alignCenter(),

            'start_date' => TextColumn::make('start_date')
                ->date('d/m/Y')
                ->size('xs')
                ->placeholder('—')
                ->alignCenter(),

            'end_date' => TextColumn::make('end_date')
                ->date('d/m/Y')
                ->size('xs')
                ->placeholder('—')
                ->alignCenter(),

            'country' => TextColumn::make('country')
                ->sortable()
                ->searchable()
                ->size('xs')
                ->placeholder('—')
                ->formatStateUsing(fn($state) => $state ? CountryHelper::counterName($state) : '—'),

            'donate_type' => TextColumn::make('donate_type')
                ->placeholder('—')
                ->size('xs')
                ->icon(fn(string $state) => match ($state) {
                    'Cash' => 'heroicon-o-banknotes',
                    'In_kind' => 'heroicon-o-gift',
                    default => 'heroicon-o-question-mark-circle',
                })
                ->iconColor(fn(string $state): string => match ($state) {
                    'In_kind' => 'info',
                    'Cash' => 'success',
                    default => 'gray',
                })
                ->alignCenter(),

            'office' => TextColumn::make('office')
                ->formatStateUsing(fn($state) => str($state)->headline())
                ->placeholder('—')
                ->size('xs')
                ->alignCenter(),

            'region' => TextColumn::make('region')
                ->formatStateUsing(fn($state) => str($state)->headline())
                ->placeholder('—')
                ->size('xs')
                ->alignCenter(),

            'state' => TextColumn::make('state')
                ->placeholder('—')
                ->size('xs')
                ->alignCenter(),

            'city_new' => TextColumn::make('city_new')
                ->placeholder('—')
                ->size('xs')
                ->alignCenter()
                ->formatStateUsing(fn($state) => !empty($state) ? (is_array($state) ? implode(', ', $state) : (string) $state) : '—'),

            'partner' => TextColumn::make('partner.name')
                ->label('Partner')
                ->placeholder('—')
                ->size('xs')
                ->alignCenter(),

            'description' => TextColumn::make('description')
                ->placeholder('—')
                ->size('xs')
                ->limit(30),

            'expected_households' => TextColumn::make('expected_households')
                ->label('Expected Households')
                ->size('xs')
                ->placeholder('—')
                ->alignCenter(),

            'expected_individuals' => TextColumn::make('expected_individuals')
                ->label('Expected Individuals')
                ->size('xs')
                ->placeholder('—')
                ->alignCenter(),

            'proposal' => IconColumn::make('proposal')
                ->boolean()
                ->size('xs')
                ->alignCenter(),

            'mou_fa' => IconColumn::make('mou_fa')
                ->boolean()
                ->size('xs')
                ->alignCenter(),

            'report' => IconColumn::make('report')
                ->boolean()
                ->size('xs')
                ->alignCenter(),

            'interim_report' => IconColumn::make('interim_report')
                ->boolean()
                ->size('xs')
                ->alignCenter(),

            'objection' => TextColumn::make('objection')
                ->label('Objection')
                ->badge()
                ->formatStateUsing(fn($state) => $state ? 'Objection' : 'No Objections')
                ->color(fn($state) => $state ? 'danger' : 'success')
                ->size('xs')
                ->alignCenter(),

            'objection_reason' => TextColumn::make('objection_reason')
                ->label('Objection Reason')
                ->placeholder('—')
                ->limit(30)
                ->tooltip(fn($record) => $record->objection_reason)
                ->size('xs'),

            'interim_report_due_date' => TextColumn::make('interim_report_due_date')
                ->date('d/m/Y')
                ->size('xs')
                ->placeholder('—')
                ->alignCenter(),

            'completion_report_due_date' => TextColumn::make('completion_report_due_date')
                ->date('d/m/Y')
                ->size('xs')
                ->placeholder('—')
                ->alignCenter(),

            'status' => TextColumn::make('status')
                ->label('Phase')
                ->size('xs')
                ->placeholder('—')
                ->alignCenter(),

            'sub_phase' => TextColumn::make('sub_phase')
                ->label('Sub-phase')
                ->size('xs')
                ->placeholder('—'),

            'why_pendding' => TextColumn::make('why_pendding')
                ->label('Reason')
                ->size('xs')
                ->placeholder('—')
                ->limit(30),

            'donner_name' => TextColumn::make('donner_name')->placeholder('—')
                ->size('xs'),

            'destination' => TextColumn::make('destination')
                ->size('xs')
                ->placeholder('—'),

            'container_order_num' => TextColumn::make('container_order_num')->placeholder('—')
                ->size('xs'),

            'donation_description' => TextColumn::make('donation_description')
                ->size('xs')
                ->placeholder('—')
                ->limit(30),

            'shipping' => TextColumn::make('shipping')
                ->size('xs')
                ->placeholder('—'),

            'handling' => TextColumn::make('handling')
                ->size('xs')
                ->placeholder('—'),

            'tracking_number' => TextColumn::make('tracking_number')
                ->size('xs')
                ->placeholder('—'),

            'valuation' => TextColumn::make('valuation')
                ->size('xs')
                ->money('USD')
                ->placeholder('—'),

            'distribution_cost' => TextColumn::make('distribution_cost')
                ->size('xs')
                ->money('USD')
                ->placeholder('—'),

            'bill_of_lading' => TextColumn::make('bill_of_lading')
                ->size('xs')
                ->placeholder('—')
                ->limit(30),

            'tracking_link' => TextColumn::make('tracking_link')
                ->size('xs')
                ->placeholder('—')
                ->limit(30),

            'valuation_link' => TextColumn::make('valuation_link')
                ->size('xs')
                ->placeholder('—')
                ->limit(30),

            'delivery_confirmation' => TextColumn::make('delivery_confirmation')
                ->size('xs')
                ->placeholder('—')
                ->limit(30),

            'donor_cost' => TextColumn::make('donor_cost')
                ->size('xs')
                ->money('USD')
                ->placeholder('—'),

            'award_amount' => TextColumn::make('award_amount')
                ->size('xs')
                ->label('Award Amount')
                ->money('USD')
                ->placeholder('—'),

            'cost_per_unit' => TextColumn::make('cost_per_unit')
                ->size('xs')
                ->label('Cost Per Unit')
                ->money('USD')
                ->placeholder('—'),

            'category_id' => TextColumn::make('category.name')
                ->size('xs')
                ->label('Main Category')
                ->limit(18)
                ->placeholder('—')
                ->sortable()
                ->alignCenter(),

            'sub_category_id' => TextColumn::make('subCategory.name')
                ->size('xs')
                ->label('Sub Category')
                ->placeholder('—')
                ->alignCenter(),

            'child_category_id' => TextColumn::make('childCategory.name')
                ->size('xs')
                ->label('Child Category')
                ->placeholder('—')
                ->alignCenter(),

            'project_type' => TextColumn::make('project_type')
                ->size('xs')
                ->label('Project Type')
                ->formatStateUsing(fn($state) => str($state)->headline())
                ->placeholder('—')
                ->alignCenter(),

            'program_duration' => TextColumn::make('program_duration')
                ->size('xs')
                ->formatStateUsing(fn($state) => str($state)->headline())
                ->placeholder('—')
                ->alignCenter(),

            'program_for' => TextColumn::make('program_for')
                ->size('xs')
                ->formatStateUsing(fn($state) => str($state)->headline())
                ->placeholder('—')
                ->alignCenter(),

            'donation_category_id' => TextColumn::make('donationCategory.name')
                ->size('xs')
                ->label('Donation Category')
                ->placeholder('—')
                ->alignCenter(),

            'donation_sub_category_id' => TextColumn::make('donationSubCategory.name')
                ->size('xs')
                ->label('Donation Sub Category')
                ->placeholder('—')
                ->alignCenter(),

            'donation_child_category_id' => TextColumn::make('donation_child_category_id')
                ->state(fn ($record) => $record->donationChildCategoryNames())
                ->size('xs')
                ->label('Donation Child Category')
                ->placeholder('—')
                ->alignCenter(),

            'goals' => TextColumn::make('goals.name')
                ->size('xs')
                ->badge()
                ->separator(',')
                ->label('SDG Goals')
                ->placeholder('—'),

            'beneficiaryTypes' => TextColumn::make('beneficiaryTypes.name')
                ->size('xs')
                ->badge()
                ->separator(',')
                ->label('Beneficiary Types')
                ->placeholder('—'),

            'sustainability' => TextColumn::make('sustainability')
                ->size('xs')
                ->label('Sustainability')
                ->formatStateUsing(fn($state) => str($state)->headline())
                ->placeholder('—')
                ->alignCenter(),

            'families_households' => TextColumn::make('families_households')->placeholder('—')->size('xs'),
            'individuals' => TextColumn::make('individuals')->placeholder('—')->size('xs'),

            'boys' => TextColumn::make('boys')->placeholder('—')->alignCenter()->size('xs'),
            'girls' => TextColumn::make('girls')->placeholder('—')->alignCenter()->size('xs'),
            'total_children' => TextColumn::make('total_children')->placeholder('—')->alignCenter()->size('xs'),

            'adult_male' => TextColumn::make('adult_male')->placeholder('—')->alignCenter()->size('xs'),
            'adult_female' => TextColumn::make('adult_female')->placeholder('—')->alignCenter()->size('xs'),
            'total_adults' => TextColumn::make('total_adults')->placeholder('—')->alignCenter()->size('xs'),

            'elderly_male' => TextColumn::make('elderly_male')->placeholder('—')->alignCenter()->size('xs'),
            'elderly_female' => TextColumn::make('elderly_female')->placeholder('—')->alignCenter()->size('xs'),
            'total_elderly' => TextColumn::make('total_elderly')->placeholder('—')->alignCenter()->size('xs'),

            'disabled_male' => TextColumn::make('disabled_male')->label('PWSN Male')->placeholder('—')->alignCenter()->size('xs'),
            'disabled_female' => TextColumn::make('disabled_female')->label('PWSN Female')->placeholder('—')->alignCenter()->size('xs'),
            'total_disabled' => TextColumn::make('total_disabled')->label('Total PWSN')->placeholder('—')->alignCenter()->size('xs'),

            'meat_protein' => TextColumn::make('meat_protein')->label('Meat Protein')->placeholder('—')->alignCenter()->size('xs'),
            'food_parcel' => TextColumn::make('food_parcel')->label('Food Parcel')->placeholder('—')->alignCenter()->size('xs'),
            'calories' => TextColumn::make('calories')->placeholder('—')->alignCenter()->size('xs'),
            'meals' => TextColumn::make('meals')->placeholder('—')->alignCenter()->size('xs'),

            'wells' => TextColumn::make('wells')->placeholder('—')->size('xs'),
            'water_truck' => TextColumn::make('water_truck')->placeholder('—')->alignCenter()->size('xs'),
            'water_bottles' => TextColumn::make('water_bottles')->placeholder('—')->alignCenter()->size('xs'),
            'liters' => TextColumn::make('liters')->placeholder('—')->size('xs'),

            'consultations' => TextColumn::make('consultations')->placeholder('—')->alignCenter()->size('xs'),
            'surgeries' => TextColumn::make('surgeries')->placeholder('—')->alignCenter()->size('xs'),
            'trainees' => TextColumn::make('trainees')->placeholder('—')->alignCenter()->size('xs'),

            'shelter' => TextColumn::make('shelter')->placeholder('—')->size('xs'),
            'mothers_and_newborns' => TextColumn::make('mothers_and_newborns')->placeholder('—')->alignCenter()->size('xs'),
            'shelter_displaced' => TextColumn::make('shelter_displaced')->label('IDPs & Refugees')->placeholder('—')->alignCenter()->size('xs'),
            'orphans' => TextColumn::make('orphans')->placeholder('—')->size('xs'),
            'animals' => TextColumn::make('animals')->placeholder('—')->alignCenter()->size('xs'),
            'masjid' => TextColumn::make('masjid')->placeholder('—')->alignCenter()->size('xs'),
            'total_beneficiaries' => TextColumn::make('total_beneficiaries')->label('Total Beneficiaries')->placeholder('—')->size('xs'),

            'documents_link' => TextColumn::make('documents_link')->size('xs')->placeholder('—')->limit(30),
            'media_link' => TextColumn::make('media_link')->size('xs')->placeholder('—')->limit(30),
            'air_link' => TextColumn::make('air_link')->size('xs')->placeholder('—')->limit(30),
            'program_report_link' => TextColumn::make('program_report_link')->size('xs')->placeholder('—')->limit(30),

            'notes' => TextColumn::make('notes')->placeholder('—')->limit(30)->size('xs'),
        ];

        $columns = [];

        foreach ($this->getSelectedColumns() as $key) {
            if (isset($allPossibleColumns[$key])) {
                $columns[] = $allPossibleColumns[$key];
            }
        }

        if (empty($columns)) {
            return [];
        }

        return array_filter($columns);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('showAll')
                ->label('Unhide All')
                ->icon('heroicon-o-eye')
                ->visible(fn() => ! empty($this->hiddenProjectIds) && (auth()->user()?->can('Hide:Report') ?? false))
                ->action(function () {
                    $this->hiddenProjectIds = [];
                    $this->resetTable();
                    Notification::make()
                        ->title('All hidden rows restored')
                        ->success()
                        ->send();
                }),
            Action::make('generateReport')
                ->label('Generate Report')
                ->icon('heroicon-o-document-chart-bar')
                ->submit('show')
                ->formId('project-report-form')
                ->extraAttributes(['class' => 'fi-action-bar-divider-after']),
            Action::make('export')
                ->label('Export Data')
                ->icon('heroicon-o-arrow-down-tray')
                ->tooltip('Download the matching report rows and selected columns as Excel')
                ->extraAttributes(['class' => 'fi-action-bar-divider-after'], merge: true)
                ->before(function (Action $action) {
                    if (empty($this->getSelectedColumns())) {
                        Notification::make()
                            ->title('No Columns Selected')
                            ->body('Please select at least one column category or field before exporting.')
                            ->warning()
                            ->send();

                        $action->halt();
                        return;
                    }
                    try {
                        if (! $this->getFilteredTableQuery()?->exists()) {
                            Notification::make()
                                ->title('No Data to Export')
                                ->body('There are no report records matching your current filter criteria.')
                                ->danger()
                                ->send();

                            $action->halt();
                            return;
                        }
                    } catch (\Throwable $e) {
                        Notification::make()
                            ->title('Export Failed')
                            ->body('An error occurred while preparing your export: ' . $e->getMessage())
                            ->danger()
                            ->send();

                        $action->halt();
                    }
                })
                ->action(fn () => app(ProgramReportWorkbook::class)->download(
                    $this->getFilteredSortedTableQuery(),
                    $this->report_title ? (string) str()->slug($this->report_title, '_') : 'projects-report-' . now()->format('Y-m-d-H-i'),
                    $this->getSelectedColumns(),
                )),
            ProjectResource::exportForEditingAction(fn () => $this->getFilteredTableQuery()),
            PageLinkAction::make('readyReports', SavedReportTypeResource::class, 'Ready Reports', 'heroicon-o-document-duplicate'),
            PageLinkAction::make('reportsHistory', ReportHistoryResource::class, 'Reports History', 'heroicon-o-clock'),
        ];
    }

    /// Window Part

    public array $openReportWindows = [];

    #[On('close-window')]
    public function closeReportWindow(string $windowId): void
    {
        unset($this->openReportWindows[$windowId]);

        $this->renderWindowCards();
        // Notification::make()
        //     ->title('Report window closed')
        //     ->info()
        //     ->send();
    }

    protected function windowCardsView(): View
    {
        return view('crs.filament.windows.report-cards', [
            'openReportWindows' => $this->openReportWindows,
            'overlay' => true,
        ]);
    }
}

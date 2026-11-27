<?php

namespace App\Crs\Filament\Resources\ProjectResource\Tables;

use App\Crs\Enums\ProjectStatus;
use App\Crs\Exports\ProjectExportColumns;
use App\Crs\Helpers\CountryHelper;
use App\Crs\Models\Category;
use App\Crs\Models\DonationCategory;
use App\Crs\Models\Project;
use App\Crs\Filament\Support\ActionBars\StickyBulkActionGroup;
use App\Crs\Support\ProjectCode;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;
use Maatwebsite\Excel\Excel as MaatwebsiteExcel;
use pxlrbt\FilamentExcel\Columns\Column;
use pxlrbt\FilamentExcel\Exports\ExcelExport;

class ProjectTable
{

    public static function configure(Table $table): Table
    {
        return $table
            ->emptyStateHeading(function ($livewire): string {
                if (!self::hasProjects()) {
                    return 'No programs available';
                }

                if (method_exists($livewire, 'hasActiveSearchOrFilters') && $livewire->hasActiveSearchOrFilters()) {
                    return 'No matching programs found';
                }

                return 'Search or apply filters to display programs';
            })
            ->emptyStateDescription(function ($livewire): string {
                if (!self::hasProjects()) {
                    return 'There are no programs in the system yet. Get started by creating a new program or importing an Excel file.';
                }

                if (method_exists($livewire, 'hasActiveSearchOrFilters') && $livewire->hasActiveSearchOrFilters()) {
                    return 'No programs match your active search or filter criteria. Try adjusting your search parameters.';
                }

                return 'Select filter criteria or type in the search bar above to view matching programs.';
            })
            ->emptyStateIcon(function ($livewire): string {
                if (!self::hasProjects()) {
                    return 'heroicon-o-folder-open';
                }

                if (method_exists($livewire, 'hasActiveSearchOrFilters') && $livewire->hasActiveSearchOrFilters()) {
                    return 'heroicon-o-magnifying-glass';
                }

                return 'heroicon-o-funnel';
            })
            ->heading('Explore Programs')
            ->description(function ($livewire): ?string {
                $activeTab = $livewire->activeTab ?? null;
                $hasActiveTab = filled($activeTab) && $activeTab !== 'all';
                $hasFiltersOrSearch = method_exists($livewire, 'hasActiveSearchOrFilters') && $livewire->hasActiveSearchOrFilters();

                // If search, filters, or a specific tab is selected
                if ($hasActiveTab || $hasFiltersOrSearch) {
                    if (! $livewire->getTable()->isLoaded()) {
                        return null;
                    }

                    // The table view uses the same cached paginator when it renders the rows.
                    $livewire->getTableRecords();
                    $filteredCount = $livewire->getAllTableRecordsCount();

                    return 'Filtered Programs: ' . $filteredCount;
                }

                // Default description when on default view with no filters
                return 'All Programs: ' . cache()->remember('total_projects_count', now()->addHour(), fn() => Project::notDraft()->count());
                ;
            })
            ->searchPlaceholder('Search by program or country')
            ->paginated([5, 10, 25, 50])
            ->defaultPaginationPageOption(5)
            ->modifyQueryUsing(function (Builder $query, $livewire) {
                $from = $livewire->fromDate;
                $to = $livewire->toDate;

                return $query
                    ->when($from, fn (Builder $query, string $date) => $query->where('start_date', '>=', $date))
                    ->when($to, fn (Builder $query, string $date) => $query->where('start_date', '<=', $date))
                    ->when(! $from && ! $to, fn (Builder $query) => $query->orderByRaw('start_date IS NULL ASC'))
                    ->orderBy('start_date');
            })
            // ->headerActions([
            //     \pxlrbt\FilamentExcel\Actions\ExportAction::make('export')
            //         ->label('Export Data')
            //         ->icon('heroicon-o-document-arrow-down')
            //         // ->color('warning')
            //         // ->extraAttributes([
            //         //     'class' => 'custom-csv-header-btn'
            //         // ])
            //         ->visible(fn(): bool => auth()->user()?->can('View:ProjectsReport') ?? false)
            //         ->disabled(function ($livewire): bool {
            //             $hasSearchOrFilters = method_exists($livewire, 'hasActiveSearchOrFilters') && $livewire->hasActiveSearchOrFilters();
            //             $hasActiveTab = property_exists($livewire, 'activeTab') && $livewire->activeTab !== 'all';

            //             // Disable if neither search/filters nor a specific tab is active
            //             return !$hasSearchOrFilters && !$hasActiveTab;
            //         })
            //         ->tooltip(function ($livewire): ?string {
            //             $hasSearchOrFilters = method_exists($livewire, 'hasActiveSearchOrFilters') && $livewire->hasActiveSearchOrFilters();
            //             $hasActiveTab = property_exists($livewire, 'activeTab') && $livewire->activeTab !== 'all';

            //             if (!$hasSearchOrFilters && !$hasActiveTab) {
            //                 return 'Search, apply a filter, or select a tab first';
            //             }

            //             return null;
            //         })
            //         ->before(function ($livewire, Action $action) {
            //             // Check if filtered dataset has 0 matching records
            //             if ($livewire->getFilteredTableQuery()->count() === 0) {
            //                 Notification::make()
            //                     ->title('No Data to Export')
            //                     ->body('There are no programs matching your filter criteria to export.')
            //                     ->danger()
            //                     ->send();

            //                 // Stop the action and prevent generating/downloading the file
            //                 $action->halt();
            //             }
            //         })
            //         ->exports([
            //             ExcelExport::make('excel')
            //                 ->label('Excel (.xlsx)')
            //                 ->modifyQueryUsing(
            //                     fn($query, $livewire) =>
            //                         $livewire->getFilteredTableQuery()
            //                             // ->with('nationalities')
            //                             ->reorder()
            //                             ->orderByRaw('start_date IS NULL ASC, start_date ASC')
            //                 )
            //                 ->withColumns(ProjectExportColumns::make())
            //                 ->withFilename('programs-data' . '-' . now()->format('Y-m-d-H-i'))
            //                 ->withWriterType(MaatwebsiteExcel::XLSX),
            //         ]),
            //     CreateAction::make()
            //         ->label('New Program')
            //         ->icon('heroicon-o-plus-circle')
            //     // ->color('warning'),
            // ])
            ->columns([

                // Program code: searchable; double-click copies it (a single click does not open the row).
                TextColumn::make('project_code')
                    ->label('Program Code')
                    ->searchable()
                    ->sortable()
                    ->size('xs')
                    ->placeholder('—')
                    ->fontFamily('mono')
                    ->extraAttributes(fn($record): array => filled($record?->project_code) ? [
                        'title' => 'Double-click to copy',
                        'class' => 'cursor-copy whitespace-nowrap',
                        'x-on:click.prevent.stop' => '',
                        'x-on:dblclick.prevent.stop' => 'navigator.clipboard.writeText(' . \Illuminate\Support\Js::from($record->project_code) . "); \$tooltip('Copied', { timeout: 1500 })",
                    ] : []),

                TextColumn::make('sub_code')
                    ->limit(12)
                    ->tooltip(fn(string $state): string => $state)
                    ->searchable()
                    ->placeholder('—')
                    ->size('xs')

                    ->alignCenter(),
                TextColumn::make('title')
                    ->limit(12)
                    ->tooltip(fn(string $state): string => $state)
                    ->placeholder('—')
                    ->searchable()
                    ->size('xs')
                    ->alignCenter(),
                TextColumn::make('category.name')
                    ->label('Sector')
                    ->limit(10)
                    ->size('xs')

                    ->tooltip(fn(string $state): string => $state)
                    ->placeholder('—')
                    ->sortable()
                    ->alignCenter(),
                TextColumn::make('country')
                    ->placeholder('—')
                    ->size('xs')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $term = mb_strtolower(trim($search));
                        $countries = CountryHelper::country();
                        $code = strtoupper($term);
                        $name = $countries[$code] ?? null;
                        $label = $name === null ? $term : mb_strtolower($name);
                        $pattern = '%' . strtr($label, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';

                        $codes = $name === null
                            ? array_keys(array_filter($countries, fn(string $country): bool => str_contains(mb_strtolower($country), $term)))
                            : [$code];

                        return $query->where(function (Builder $query) use ($pattern, $codes): void {
                            $query->whereRaw("LOWER(crs_projects.country) LIKE ? ESCAPE '!'", [$pattern]);

                            if ($codes !== []) {
                                $country = $query->getQuery()->raw('UPPER(TRIM(crs_projects.country))');
                                $query->orWhereIn($country, $codes);
                            }
                        });
                    })
                    ->tooltip(fn($state) => $state ? CountryHelper::counterName($state) : '—')
                    ->alignCenter(),
                TextColumn::make('start_date')
                    ->placeholder('—')
                    ->size('xs')

                    ->date('d/m/Y')
                    ->alignCenter(),
                TextColumn::make('end_date')
                    ->placeholder('—')
                    ->size('xs')

                    ->date('d/m/Y')
                    ->alignCenter(),

                TextColumn::make('status')
                    ->placeholder('—')
                    ->size('xs')
                    // ->badge()

                    ->alignCenter(),

                TextColumn::make('donate_type')
                    ->placeholder('—')
                    ->size('xs')

                    ->formatStateUsing(fn($state) => str($state)->headline()) // Converts 'In_kind' to 'In Kind'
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

                \App\Platform\Wells\CrsProgrammeWells::column(),

            ])
            ->filtersTriggerAction(
                fn(Action $action) => $action
                    ->button()
                    ->label('Filter')
                    ->icon('heroicon-m-funnel')
                    ->color('gray') // You can change this to 'primary', 'warning', etc.
            )
            // ->defaultSort('created_at', 'desc')
            ->filtersFormWidth('xs')
            ->filters([
                \App\Platform\Wells\CrsProgrammeWells::filter(),

                SelectFilter::make('country')
                    ->label('Country')
                    ->placeholder('All countries')
                    ->native(false)
                    ->searchable()
                    ->options(fn (): array => ['__unpinned' => 'Unpinned programs'] + collect(CountryHelper::programCountryOptions())
                        ->except('PALESTINE/ EGYPT')
                        ->map(fn (string $label, string $code): string => $label === $code ? $label : "{$label} ({$code})")
                        ->all())
                    ->modifyFormFieldUsing(fn (Select $field): Select => $field->prefixIcon('heroicon-m-globe-alt'))
                    ->query(function (Builder $query, array $data): Builder {
                        $country = $data['value'] ?? null;
                        $countryCode = CountryHelper::programCountryCode();

                        if ($country === '__unpinned') {
                            return $query->whereNotIn(
                                $query->getQuery()->raw("COALESCE({$countryCode}, 'GL')"),
                                array_keys(CountryHelper::programMapCentroids()),
                            );
                        }

                        return $query->when(is_string($country) && filled($country), fn (Builder $query): Builder =>
                            $query->whereRaw($countryCode . ' = ?', [$country]));
                    }),

                Filter::make('status_filter')
                    ->form([
                        Section::make('Status')
                            ->collapsible()
                            ->compact()
                            ->schema([
                                CheckboxList::make('statuses')
                                    ->hiddenLabel()
                                    ->options(ProjectStatus::selectableOptions()),
                            ]),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query->when(
                            !empty($data['statuses']),
                            fn(Builder $q) => $q->whereIn('status', $data['statuses'])
                        );
                    })
                    ->indicateUsing(function (array $data): array {
                        if (empty($data['statuses'])) {
                            return [];
                        }
                        return ['Status: ' . implode(', ', $data['statuses'])];
                    }),

                Filter::make('donate_type_filter')
                    ->form([
                        Section::make('Donate Type')
                            ->collapsible()
                            ->compact()
                            ->schema([
                                CheckboxList::make('donate_types')
                                    ->hiddenLabel()
                                    ->options([
                                        'cash' => 'Cash',
                                        'in_kind' => 'In-Kind',
                                    ]),
                            ]),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query->when(
                            !empty($data['donate_types']),
                            fn(Builder $q) => $q->whereIn('donate_type', $data['donate_types'])
                        );
                    })
                    ->indicateUsing(function (array $data): array {
                        if (empty($data['donate_types'])) {
                            return [];
                        }
                        $labels = collect($data['donate_types'])->map(fn($type) => ucfirst(str_replace('_', '-', $type)))->all();
                        return ['Donate Type: ' . implode(', ', $labels)];
                    }),

                // Filter by the parts of the program code (P-KE-EDU-2026-00001).
                Filter::make('project_code')
                    ->form([
                        Section::make('Program Code')
                            ->collapsible()
                            ->compact()
                            ->schema([
                                CheckboxList::make('code_offices')
                                    ->label('Office')
                                    ->options(collect(ProjectCode::OFFICES)->mapWithKeys(fn($code) => [$code => $code])->all())
                                    ->columns(3),
                                CheckboxList::make('code_programs')
                                    ->label('Program type')
                                    ->options(collect(ProjectCode::PROGRAMS)->mapWithKeys(fn($name, $code) => [$code => "{$code} – {$name}"])->all()),
                                CheckboxList::make('code_years')
                                    ->options(fn(): array => cache()->remember(
                                        'project_code_years',
                                        now()->addHour(),
                                        fn() =>
                                            Project::query()->whereNotNull('project_code')
                                                ->selectRaw('DISTINCT SUBSTRING(project_code, 10, 4) as y')
                                                ->orderByDesc('y')
                                                ->pluck('y', 'y')
                                                ->all()
                                    ))->columns(3)
                            ]),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $part = function (Builder $q, array $values, callable $pattern) {
                            $q->where(function (Builder $w) use ($values, $pattern) {
                                foreach ($values as $v) {
                                    $w->orWhere('project_code', 'like', $pattern($v));
                                }
                            });
                        };

                        return $query
                            ->when(!empty($data['code_offices']), fn(Builder $q) => $part($q, $data['code_offices'], fn($v) => "P-{$v}-%"))
                            ->when(!empty($data['code_programs']), fn(Builder $q) => $part($q, $data['code_programs'], fn($v) => "P-__-{$v}-%"))
                            ->when(!empty($data['code_years']), fn(Builder $q) => $part($q, $data['code_years'], fn($v) => "P-__-___-{$v}-%"));
                    })
                    ->indicateUsing(function (array $data): array {
                        $parts = array_filter([
                            !empty($data['code_offices']) ? 'Office: ' . implode(', ', $data['code_offices']) : null,
                            !empty($data['code_programs']) ? 'Program: ' . implode(', ', $data['code_programs']) : null,
                            !empty($data['code_years']) ? 'Year: ' . implode(', ', $data['code_years']) : null,
                        ]);

                        return $parts ? ['Code – ' . implode(' · ', $parts)] : [];
                    }),

                Filter::make('category.name')
                    ->form([
                        Section::make('Sector')
                            ->collapsible()
                            ->compact()
                            ->schema([
                                CheckboxList::make('sectors')
                                    ->hiddenLabel()
                                    ->searchable()
                                    ->searchPrompt('Search sector...')
                                    ->options(
                                        ['none' => 'Uncategorized'] +
                                        Category::whereNull('main_category_id')->pluck('name', 'id')->toArray()
                                    )
                                    ->extraAttributes([
                                        'class' => 'limit-5-options',
                                    ]),
                            ]),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $sectors = $data['sectors'] ?? [];

                        if (empty($sectors)) {
                            return $query;
                        }

                        $includeUncategorized = in_array('none', $sectors, true);
                        $categoryIds = array_values(array_filter($sectors, fn($id) => $id !== 'none'));

                        return $query->where(function (Builder $w) use ($includeUncategorized, $categoryIds) {
                            if (!empty($categoryIds)) {
                                $w->whereIn('category_id', $categoryIds)
                                    ->orWhereIn('sub_category_id', $categoryIds)
                                    ->orWhereIn('child_category_id', $categoryIds);
                            }

                            if ($includeUncategorized) {
                                $w->orWhere(function (Builder $nullQuery) {
                                    $nullQuery->whereNull('category_id')
                                        ->whereNull('sub_category_id')
                                        ->whereNull('child_category_id');
                                });
                            }
                        });
                    })
                    ->indicateUsing(function (array $data): array {
                        $sectors = $data['sectors'] ?? [];

                        if (empty($sectors)) {
                            return [];
                        }

                        $labels = [];

                        if (in_array('none', $sectors, true)) {
                            $labels[] = 'Uncategorized';
                        }

                        $categoryIds = array_values(array_filter($sectors, fn($id) => $id !== 'none'));

                        if (!empty($categoryIds)) {
                            $sectorNames = once(fn() => Category::whereIn('id', $categoryIds)->pluck('name')->all());
                            $labels = array_merge($labels, $sectorNames);
                        }

                        return ['Sector: ' . implode(', ', $labels)];
                    })
                // Filter::make('category.name')
                //     ->form([
                //         Section::make('Sector')
                //             ->collapsible()
                //             ->compact()
                //             ->schema([
                //                 CheckboxList::make('sectors')
                //                     ->hiddenLabel()
                //                     ->searchable()
                //                     ->searchPrompt('Search sector...')
                //                     ->options(Category::where('parent_id', null)->pluck('name', 'id'))
                //                     ->extraAttributes([
                //                         'class' => 'limit-5-options',
                //                     ])
                //             ]),
                //     ])
                //     ->query(function (Builder $query, array $data): Builder {
                //         return $query->when(
                //             !empty($data['sectors']),
                //             fn(Builder $q) => $q->where(fn(Builder $w) => $w
                //                 ->whereIn('category_id', $data['sectors'])
                //                 ->orWhereIn('sub_category_id', $data['sectors'])
                //                 ->orWhereIn('child_category_id', $data['sectors']))
                //         );
                //     })
                //     ->indicateUsing(function (array $data): array {
                //         if (empty($data['sectors'])) {
                //             return [];
                //         }

                //         $sectorNames = once(fn() => Category::whereIn('id', $data['sectors'])->pluck('name')->all());

                //         return ['Sector: ' . implode(', ', $sectorNames)];
                //     })
            ])
            ->deferFilters(false)
            ->actions([
                // ActionGroup::make([

                Action::make('view')
                    ->extraAttributes([
                        'class' => 'hidden',
                    ])
                    ->size('xs')
                    ->action(fn(Project $record, $livewire) => $livewire->openProgramWindow($record->id))
                    ->visible(fn($record): bool => auth()->user()?->can('View:Project', $record) ?? false)
                    ->color('gray'),

                //      ViewAction::make()
                // ->size('xs')
                // ->extraAttributes([
                //     'class' => 'hidden',
                // ])
                // ->modalHeading('Program Data')
                // ->modalSubmitAction(false)
                // ->modalCancelActionLabel('Close')
                // ->modalWidth('6xl')
                // ->stickyModalHeader()
                // ->stickyModalFooter()
                // ->slideOver()
                // ->color('gray'),
                EditAction::make()
                    ->size('xs')
                    // ->badge()

                    ->color('warning')
                    ->extraAttributes([
                        'class' => 'inline-flex items-center justify-center font-semibold  px-2 py-1.5 rounded-md bg-amber-500/10 text-amber-700  cursor-pointer transition-all duration-200 ease-in-out hover:scale-105 hover:shadow-sm active:scale-95',
                    ]),

                DeleteAction::make()
                    // ->badge()
                    ->size('xs')
                    ->modalHeading(fn($record) => "Delete Program: {$record->project_code}")
                    ->modalDescription('Please review the program details below before confirming the deletion.')
                    ->modalContent(fn($record) => new HtmlString("
                            <div class='space-y-4 text-sm'>
                                <!-- Program Summary Card -->
                                <div class='rounded-xl bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 shadow-sm overflow-hidden'>
                                    <!-- Header / Title Section (Moved to Top) -->
                                    <div class='bg-gray-50 dark:bg-gray-800/50 px-4 py-3 border-b border-gray-200 dark:border-gray-800'>
                                        <span class='block text-[11px] uppercase tracking-wider text-gray-400 dark:text-gray-500 font-semibold'>Program Title</span>
                                        <span class='text-gray-900 dark:text-gray-100 font-bold text-base leading-snug'>" . ($record->title ?? '—') . "</span>
                                    </div>

                                    <!-- Details Grid -->
                                    <div class='p-4 grid grid-cols-2 gap-4 text-gray-600 dark:text-gray-400'>
                                        <div>
                                            <span class='block text-[11px] uppercase tracking-wider text-gray-400 dark:text-gray-500 font-semibold'>Program Code</span>
                                            <span class='font-mono text-gray-900 dark:text-gray-200 font-semibold'>" . ($record->project_code ?? '—') . "</span>
                                        </div>
                                        <div>
                                            <span class='block text-[11px] uppercase tracking-wider text-gray-400 dark:text-gray-500 font-semibold'>Country</span>
                                            <span class='text-gray-900 dark:text-gray-200 font-medium'>" . ($record->country ?? '—') . "</span>
                                        </div>
                                        <div>
                                            <span class='block text-[11px] uppercase tracking-wider text-gray-400 dark:text-gray-500 font-semibold'>Sector</span>
                                            <span class='text-gray-900 dark:text-gray-200 font-medium'>" . (($record->category?->name) ? str($record->category->name)->headline() : '—') . "</span>
                                        </div>
                                        <div>
                                            <span class='block text-[11px] uppercase tracking-wider text-gray-400 dark:text-gray-500 font-semibold'>Status</span>
                                            <span class='text-gray-900 dark:text-gray-200 font-medium'>" . ($record->status?->getLabel() ?? '—') . "</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        "))
                    // ->disabled(fn() => auth()->user()->can('Delete::Project') ?? false)
                    // ->badge()
                    ->extraAttributes([
                        'class' => 'inline-flex items-center justify-center font-semibold  px-2 py-1.5 rounded-md bg-red-500/10  cursor-pointer transition-all duration-200 ease-in-out hover:scale-105 hover:shadow-sm active:scale-95',
                    ]),
                // ]),


                ActionGroup::make([
                    RestoreAction::make(),
                    ForceDeleteAction::make(),
                ]),

            ])
            ->recordUrl(null) // 1. Disable row navigation click
            ->recordAction('view') // 2. Trigger the modal instead
            ->actionsColumnLabel(new HtmlString('<div class="text-center">Actions</div>'))
            ->actionsAlignment('end')
            ->toolbarActions([
                StickyBulkActionGroup::make([
                    BulkAction::make('openInWindows')
                        ->label('Open in Windows')
                        ->icon('heroicon-o-window')
                        ->color('info')
                        ->action(function (Collection $records, $livewire) {
                            // Enforce max 4 records limit per bulk action execution
                            if ($records->count() > 4) {
                                Notification::make()
                                    ->title('Too Many Records Selected')
                                    ->body('Please select a maximum of 4 records to open at once.')
                                    ->warning()
                                    ->send();
                                return;
                            }

                            $livewire->openMultipleProgramWindows($records->modelKeys());
                        })
                        ->deselectRecordsAfterCompletion(),
                    // EditBultkAction::make(),
                    DeleteBulkAction::make(),
                    // RestoreBulkAction::make(),
                    // ForceDeleteBulkAction::make(),
                ]),
            ]);
    }

    protected static function hasProjects(): bool
    {
        return once(fn() => Project::exists());
    }

    /**
     * Export columns reordered and formatted to match ProjectsReport (USD currency formatting, array fallbacks).
     */
    // protected static function exportColumns(): array
    // {
    //     return [
    //         // --- Basic Info ---
    //         Column::make('sub_code')->heading('Submittable code'),
    //         Column::make('title')->heading('Project Name'),
    //         Column::make('status')->heading('Status'),
    //         Column::make('state')->heading('State'),
    //         Column::make('donate_type')->heading('Donate Type'),
    //         Column::make('start_date')
    //             ->heading('Start Date')
    //             ->getStateUsing(fn($record) => $record->start_date ? \Carbon\Carbon::parse($record->start_date)->format('d/m/Y') : '-'),
    //         Column::make('end_date')
    //             ->heading('End Date')
    //             ->getStateUsing(fn($record) => $record->end_date ? \Carbon\Carbon::parse($record->end_date)->format('d/m/Y') : '-'),
    //         Column::make('region')->heading('Region'),
    //         Column::make('country')
    //             ->heading('Country')
    //             ->getStateUsing(fn($record) => $record->country ? CountryHelper::counterName($record->country) : '-'),
    //         Column::make('city_new')
    //             ->heading('Cities')
    //             ->getStateUsing(fn($record) => !empty($record->city_new)
    //                 ? (is_array($record->city_new) ? implode(', ', $record->city_new) : (string) $record->city_new)
    //                 : '-'),
    //         Column::make('office')->heading('Office'),
    //         Column::make('partner.name')->heading('Partner'),
    //         Column::make('category.name')->heading('Sector'),
    //         Column::make('subCategory.name')->heading('Sub Category'),
    //         Column::make('description')->heading('Description'),

    //         // --- Tracking ---
    //         Column::make('proposal')
    //             ->heading('Proposal')
    //             ->getStateUsing(fn($record) => $record->proposal ? 'Yes' : 'No'),
    //         Column::make('mou_fa')
    //             ->heading('Signed MOU or FA')
    //             ->getStateUsing(fn($record) => $record->mou_fa ? 'Yes' : 'No'),
    //         Column::make('report')
    //             ->heading('Completion Report')
    //             ->getStateUsing(fn($record) => $record->report ? 'Yes' : 'No'),

    //         Column::make('interim_report')
    //             ->heading('Interim Report')
    //             ->getStateUsing(fn($record) => $record->interim_report ? 'Yes' : 'No'),

    //         Column::make('interim_report_due_date')
    //             ->heading('Interim Report Due Date')
    //             ->getStateUsing(fn($record) => $record->interim_report_due_date ? \Carbon\Carbon::parse($record->interim_report_due_date)->format('d/m/Y') : '-'),
    //         Column::make('completion_report_due_date')
    //             ->heading('Completion Report Due Date')
    //             ->getStateUsing(fn($record) => $record->completion_report_due_date ? \Carbon\Carbon::parse($record->completion_report_due_date)->format('d/m/Y') : '-'),

    //         Column::make('why_pendding')->heading('Reason'),
    //         Column::make('status_note')->heading('Status Note'),

    //         // --- In-Kind ---
    //         Column::make('donner_name')->heading('Donor Name'),
    //         Column::make('destination')->heading('Destination'),
    //         Column::make('container_order_num')->heading('Container Order Num'),
    //         Column::make('donation_description')->heading('Donation Description'),
    //         Column::make('shipping')->heading('Shipping'),
    //         Column::make('handling')->heading('Handling'),
    //         Column::make('tracking_number')->heading('Tracking Number'),
    //         Column::make('valuation')
    //             ->heading('Valuation')
    //             ->getStateUsing(fn($record) => filled($record->valuation) ? '$' . number_format((float) $record->valuation, 2) : '-'),
    //         Column::make('distribution_cost')
    //             ->heading('Distribution Cost')
    //             ->getStateUsing(fn($record) => filled($record->distribution_cost) ? '$' . number_format((float) $record->distribution_cost, 2) : '-'),
    //         Column::make('bill_of_lading')->heading('Bill Of Lading'),
    //         Column::make('tracking_link')->heading('Tracking Link'),
    //         Column::make('valuation_link')->heading('Valuation Link'),
    //         Column::make('delivery_confirmation')->heading('Delivery Confirmation'),

    //         // --- Financial ---
    //         Column::make('donor_cost')
    //             ->heading('Donor Cost')
    //             ->getStateUsing(fn($record) => filled($record->donor_cost) ? '$' . number_format((float) $record->donor_cost, 2) : '-'),
    //         Column::make('award_amount')
    //             ->heading('Award Amount')
    //             ->getStateUsing(fn($record) => filled($record->award_amount) ? '$' . number_format((float) $record->award_amount, 2) : '-'),
    //         Column::make('cost_per_unit')
    //             ->heading('Cost Per Unit')
    //             ->getStateUsing(fn($record) => filled($record->cost_per_unit) ? '$' . number_format((float) $record->cost_per_unit, 2) : '-'),

    //         // --- Classification ---
    //         Column::make('childCategory.name')->heading('Child Category'),
    //         Column::make('donationCategory.name')->heading('Donation Category'),
    //         Column::make('donationSubCategory.name')->heading('Donation Sub Category'),
    //         Column::make('donationChildCategory.name')
    //             ->heading('Donation Child Category')
    //             ->getStateUsing(function ($record) {
    //                 if (filled($record->donation_child_category_id) && is_array($record->donation_child_category_id)) {
    //                     return DonationCategory::whereIn('id', $record->donation_child_category_id)->pluck('name')->implode(', ') ?: '-';
    //                 }
    //                 return $record->donationChildCategory?->name ?? '-';
    //             }),
    //         Column::make('donation_for')->heading('Donation For'),
    //         Column::make('project_type')->heading('Project Type'),
    //         Column::make('goals')
    //             ->heading('Goals')
    //             ->getStateUsing(fn($record) => $record->goals?->pluck('name')->implode(', ') ?: '-'),
    //         Column::make('beneficiaryTypes')
    //             ->heading('Beneficiary Types')
    //             ->getStateUsing(fn($record) => $record->beneficiaryTypes?->pluck('name')->implode(', ') ?: '-'),

    //         // --- Impact ---
    //         Column::make('families_households')->heading('Families Households'),
    //         Column::make('individuals')->heading('Individuals'),
    //         Column::make('total_beneficiaries')->heading('Total Beneficiaries'),
    //         Column::make('boys')->heading('Boys'),
    //         Column::make('girls')->heading('Girls'),
    //         Column::make('total_children')->heading('Total Children'),
    //         Column::make('elderly_male')->heading('Elderly Male'),
    //         Column::make('elderly_female')->heading('Elderly Female'),
    //         Column::make('total_elderly')->heading('Total Elderly'),
    //         Column::make('adult_male')->heading('Adult Male'),
    //         Column::make('adult_female')->heading('Adult Female'),
    //         Column::make('total_adults')->heading('Total Adults'),
    //         Column::make('mothers_and_newborns')->heading('Mothers & Newborns'),
    //         Column::make('displaced_male')->heading('Displaced Male'),
    //         Column::make('displaced_female')->heading('Displaced Female'),
    //         Column::make('total_displaced')->heading('Total Displaced'),
    //         Column::make('animals')->heading('Animals'),
    //         Column::make('shelter_disabled')->heading('Disabled Persons'),
    //         Column::make('water_truck')->heading('Water Truck'),
    //         Column::make('water_bottles')->heading('Water Bottles'),
    //         Column::make('calories')->heading('Calories'),
    //         Column::make('consultations')->heading('Consultations'),
    //         Column::make('surgeries')->heading('Surgeries'),
    //         Column::make('trainees')->heading('Trainees'),
    //         Column::make('shelter')->heading('Shelter'),
    //         Column::make('liters')->heading('Liters'),
    //         Column::make('wells')->heading('Wells'),
    //         Column::make('meals')->heading('Meals'),
    //         Column::make('masjid')->heading('Masjid'),
    //         Column::make('orphans')->heading('Orphans'),

    //         // --- Documentation ---
    //         Column::make('documents_link')->heading('Documents Link'),
    //         Column::make('media_link')->heading('Media Link'),
    //         Column::make('air_link')->heading('Air Link'),
    //         Column::make('program_report_link')->heading('Project Report (By D&R Unit)'),
    //         Column::make('notes')->heading('Notes'),
    //     ];
    // }
}

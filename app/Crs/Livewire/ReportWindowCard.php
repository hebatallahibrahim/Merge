<?php

namespace App\Crs\Livewire;

use App\Crs\Enums\ProjectStatus;
use App\Crs\Exports\ProgramReportWorkbook;
use App\Crs\Filament\Resources\ProjectResource;
use App\Crs\Helpers\CountryHelper;
use App\Crs\Models\Category;
use App\Crs\Models\Project;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Actions\ViewAction;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Support\Contracts\TranslatableContentDriver;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ReportWindowCard extends Component implements HasTable, HasForms, HasActions
{
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;

    // Locked: the browser may never change what this window queries (filters / columns).
    #[Locked]
    public array $windowData;

    // "Total Records" is counted once per window (and again only after rows are hidden / unhidden)
    // instead of on every single render.
    public ?int $totalCount = null;
    public bool $isMinimized = false;
    public bool $isMaximized = false;
    public array $hiddenProjectIds = [];

    public function mount(array $windowData)
    {
        $this->windowData = $windowData;
    }

    public function toggleMinimize()
    {
        $this->isMinimized = !$this->isMinimized;
    }

    public function toggleMaximize()
    {
        $this->isMaximized = !$this->isMaximized;
    }

    public function closeWindow()
    {
        $this->dispatch('close-report-window', windowId: $this->windowData['id']);
    }

    public function makeFilamentTranslatableContentDriver(): ?TranslatableContentDriver
    {
        return null;
    }

    protected function getSelectedColumns(): array
    {
        return $this->windowData['selected_columns'] ?? [];
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn($query) => $query->orderByRaw('start_date IS NULL ASC, start_date ASC'))
            ->heading($this->windowData['title'] ? '' : 'Report Window')

            ->emptyStateHeading('No Data Available for This Report')
            ->emptyStateDescription('There are no active projects matching the filters applied to this window.')
            ->emptyStateIcon('heroicon-o-folder-open')
            ->emptyStateActions([
                Action::make('closeEmptyWindow')
                    ->label('Close Window')
                    ->icon('heroicon-o-x-mark')
                    ->color('gray')
                    ->button()
                    ->size('xs')
                    ->extraAttributes([
                        '@click.prevent' => 'closeWindow()',
                    ])
            ])
            ->recordUrl(fn($record) => ProjectResource::getUrl('edit', ['record' => $record]))
            ->openRecordUrlInNewTab()
            ->headerActions([
                ProjectResource::exportForEditingAction(fn () => $this->getFilteredTableQuery()),
                Action::make('showAll')
                    ->label('Unhide All')
                    ->icon('heroicon-o-eye')
                    ->visible(fn() => !empty($this->hiddenProjectIds) && auth()->user()?->can('Hide:Report') ?? false)
                    ->action(function () {
                        $this->hiddenProjectIds = [];
                        $this->totalCount = null;
                        $this->resetTable();
                        Notification::make()
                            ->title('All hidden rows restored')
                            ->success()
                            ->send();
                    }),

                Action::make('export')
                    ->label('Export Data')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->tooltip('Download the matching report rows and selected columns as Excel')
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
                            if (!$this->getFilteredTableQuery()?->exists()) {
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
                        str()->slug($this->windowData['title'] ?? 'report', '_') . '-' . now()->format('Y-m-d-H-i'),
                        $this->getSelectedColumns(),
                    )),
            ])
            ->description(fn() => 'Total Records: ' . ($this->isTableLoaded ? $this->getTotalCount() : '…'))
            ->query($this->getFilteredQuery())
            ->columns($this->getDynamicColumns())
            ->actions([
                ViewAction::make()
                    ->size('xs')
                    ->extraAttributes(['class' => 'hidden'])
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
                        $this->totalCount = null;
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
                        $this->totalCount = null;
                        $this->resetTable();
                        Notification::make()
                            ->title("{$records->count()} rows hidden")
                            ->success()
                            ->duration(2000)
                            ->send();
                    })
                    ->deselectRecordsAfterCompletion()
            ])
            // 'All' is deliberately not offered: rendering every row of a wide report in one go is what
            // makes a window freeze.
            ->paginationPageOptions([10, 25, 50])
            ->defaultPaginationPageOption(10)
            ->deferLoading();
    }

    protected function getTotalCount(): int
    {
        if ($this->totalCount !== null) {
            return $this->totalCount;
        }

        if (blank($this->getTableSearch()) && ! array_filter($this->getTableColumnSearches(), 'filled')) {
            $records = $this->getTableRecords();

            if ($records instanceof LengthAwarePaginator) {
                return $this->totalCount = $records->total();
            }
        }

        return $this->totalCount = $this->getFilteredQuery()->count();
    }

    protected function getFilteredQuery()
    {
        $filters = $this->windowData['filters'] ?? [];
        $query = Project::query()->where(fn($q) => $q->where('crs_projects.status', '!=', ProjectStatus::Draft)->orWhereNull('crs_projects.status'));

        if (!empty($this->hiddenProjectIds)) {
            $query->whereNotIn('crs_projects.id', $this->hiddenProjectIds);
        }

        foreach ($filters as $key => $value) {
            if (!is_null($value) && $value !== '') {
                if ($key === 'year') {
                    if (is_numeric($value)) {
                        $year = (int) $value;
                        $query->where('start_date', '>=', sprintf('%04d-01-01', $year))
                            ->where('start_date', '<', sprintf('%04d-01-01', $year + 1));
                    } else {
                        $query->whereYear('start_date', $value);
                    }
                } elseif ($key === 'category_id') {
                    $query->where('crs_projects.category_id', $value);
                } elseif ($key === 'status' && $value === 'hold_blocked') {
                    $query->where('crs_projects.status', ProjectStatus::PostHandoverFollowUp->value);
                } else {
                    $query->where($key, $value);
                }
            }
        }

        return $query;
    }

    protected function getDynamicColumns(): array
    {
        $allPossibleColumns = [
            'project_code' => fn() => TextColumn::make('project_code')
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

            'sub_code' => fn() => TextColumn::make('sub_code')
                ->label('Submittable code')
                ->placeholder('—')
                ->searchable()
                ->size('xs')
                ->alignCenter(),

            'title' => fn() => TextColumn::make('title')
                ->label('Project Name')
                ->limit(18)
                ->size('xs')
                ->placeholder('—')
                ->searchable()
                ->alignCenter(),

            'start_date' => fn() => TextColumn::make('start_date')
                ->date('d/m/Y')
                ->size('xs')
                ->placeholder('—')
                ->alignCenter(),

            'end_date' => fn() => TextColumn::make('end_date')
                ->date('d/m/Y')
                ->size('xs')
                ->placeholder('—')
                ->alignCenter(),

            'country' => fn() => TextColumn::make('country')
                ->sortable()
                ->searchable()
                ->size('xs')
                ->placeholder('—')
                ->formatStateUsing(fn($state) => $state ? CountryHelper::counterName($state) : '—'),

            'donate_type' => fn() => TextColumn::make('donate_type')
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

            'office' => fn() => TextColumn::make('office')
                ->formatStateUsing(fn($state) => str($state)->headline())
                ->placeholder('—')
                ->size('xs')
                ->alignCenter(),

            'region' => fn() => TextColumn::make('region')
                ->formatStateUsing(fn($state) => str($state)->headline())
                ->placeholder('—')
                ->size('xs')
                ->alignCenter(),

            'state' => fn() => TextColumn::make('state')
                ->placeholder('—')
                ->size('xs')
                ->alignCenter(),

            'city_new' => fn() => TextColumn::make('city_new')
                ->placeholder('—')
                ->size('xs')
                ->alignCenter()
                ->formatStateUsing(fn($state) => !empty($state) ? (is_array($state) ? implode(', ', $state) : (string) $state) : '—'),

            'partner' => fn() => TextColumn::make('partner.name')
                ->label('Partner')
                ->placeholder('—')
                ->size('xs')
                ->alignCenter(),

            'description' => fn() => TextColumn::make('description')
                ->placeholder('—')
                ->size('xs')
                ->limit(30),

            'expected_households' => fn() => TextColumn::make('expected_households')
                ->label('Expected Households')
                ->size('xs')
                ->placeholder('—')
                ->alignCenter(),

            'expected_individuals' => fn() => TextColumn::make('expected_individuals')
                ->label('Expected Individuals')
                ->size('xs')
                ->placeholder('—')
                ->alignCenter(),

            'proposal' => fn() => IconColumn::make('proposal')->boolean()->size('xs')->alignCenter(),
            'mou_fa' => fn() => IconColumn::make('mou_fa')->boolean()->size('xs')->alignCenter(),
            'report' => fn() => IconColumn::make('report')->boolean()->size('xs')->alignCenter(),
            'interim_report' => fn() => IconColumn::make('interim_report')->boolean()->size('xs')->alignCenter(),

            'objection' => fn() => TextColumn::make('objection')
                ->label('Objection')
                ->badge()
                ->formatStateUsing(fn($state) => $state ? 'Objection' : 'No Objections')
                ->color(fn($state) => $state ? 'danger' : 'success')
                ->size('xs')
                ->alignCenter(),

            'objection_reason' => fn() => TextColumn::make('objection_reason')
                ->label('Objection Reason')
                ->placeholder('—')
                ->limit(30)
                ->tooltip(fn($record) => $record->objection_reason)
                ->size('xs'),

            'interim_report_due_date' => fn() => TextColumn::make('interim_report_due_date')->date('d/m/Y')->size('xs')->placeholder('—')->alignCenter(),
            'completion_report_due_date' => fn() => TextColumn::make('completion_report_due_date')->date('d/m/Y')->size('xs')->placeholder('—')->alignCenter(),

            'status' => fn() => TextColumn::make('status')->label('Phase')->size('xs')->placeholder('—')->alignCenter(),
            'sub_phase' => fn() => TextColumn::make('sub_phase')->label('Sub-phase')->size('xs')->placeholder('—'),
            'why_pendding' => fn() => TextColumn::make('why_pendding')->label('Reason')->size('xs')->placeholder('—')->limit(30),

            'donner_name' => fn() => TextColumn::make('donner_name')->placeholder('—')->size('xs'),
            'destination' => fn() => TextColumn::make('destination')->size('xs')->placeholder('—'),
            'container_order_num' => fn() => TextColumn::make('container_order_num')->placeholder('—')->size('xs'),
            'donation_description' => fn() => TextColumn::make('donation_description')->size('xs')->placeholder('—')->limit(30),
            'shipping' => fn() => TextColumn::make('shipping')->size('xs')->placeholder('—'),
            'handling' => fn() => TextColumn::make('handling')->size('xs')->placeholder('—'),
            'tracking_number' => fn() => TextColumn::make('tracking_number')->size('xs')->placeholder('—'),
            'valuation' => fn() => TextColumn::make('valuation')->size('xs')->money('USD')->placeholder('—'),
            'distribution_cost' => fn() => TextColumn::make('distribution_cost')->size('xs')->money('USD')->placeholder('—'),
            'bill_of_lading' => fn() => TextColumn::make('bill_of_lading')->size('xs')->placeholder('—')->limit(30),
            'tracking_link' => fn() => TextColumn::make('tracking_link')->size('xs')->placeholder('—')->limit(30),
            'valuation_link' => fn() => TextColumn::make('valuation_link')->size('xs')->placeholder('—')->limit(30),
            'delivery_confirmation' => fn() => TextColumn::make('delivery_confirmation')->size('xs')->placeholder('—')->limit(30),

            'donor_cost' => fn() => TextColumn::make('donor_cost')->size('xs')->money('USD')->placeholder('—'),
            'award_amount' => fn() => TextColumn::make('award_amount')->size('xs')->label('Award Amount')->money('USD')->placeholder('—'),
            'cost_per_unit' => fn() => TextColumn::make('cost_per_unit')->size('xs')->label('Cost Per Unit')->money('USD')->placeholder('—'),

            'category_id' => fn() => TextColumn::make('category.name')->size('xs')->label('Main Category')->limit(18)->placeholder('—')->sortable()->alignCenter(),
            'sub_category_id' => fn() => TextColumn::make('subCategory.name')->size('xs')->label('Sub Category')->placeholder('—')->alignCenter(),
            'child_category_id' => fn() => TextColumn::make('childCategory.name')->size('xs')->label('Child Category')->placeholder('—')->alignCenter(),
            'project_type' => fn() => TextColumn::make('project_type')->size('xs')->label('Project Type')->formatStateUsing(fn($state) => str($state)->headline())->placeholder('—')->alignCenter(),
            'program_duration' => fn() => TextColumn::make('program_duration')->size('xs')->formatStateUsing(fn($state) => str($state)->headline())->placeholder('—')->alignCenter(),
            'program_for' => fn() => TextColumn::make('program_for')->size('xs')->formatStateUsing(fn($state) => str($state)->headline())->placeholder('—')->alignCenter(),
            'donation_category_id' => fn() => TextColumn::make('donationCategory.name')->size('xs')->label('Donation Category')->placeholder('—')->alignCenter(),
            'donation_sub_category_id' => fn() => TextColumn::make('donationSubCategory.name')->size('xs')->label('Donation Sub Category')->placeholder('—')->alignCenter(),
            'donation_child_category_id' => fn() => TextColumn::make('donation_child_category_id')
                ->state(fn ($record) => $record->donationChildCategoryNames())
                ->size('xs')->label('Donation Child Category')->placeholder('—')->alignCenter(),

            'goals' => fn() => TextColumn::make('goals.name')->size('xs')->badge()->separator(',')->label('SDG Goals')->placeholder('—'),
            'beneficiaryTypes' => fn() => TextColumn::make('beneficiaryTypes.name')->size('xs')->badge()->separator(',')->label('Beneficiary Types')->placeholder('—'),
            'sustainability' => fn() => TextColumn::make('sustainability')->size('xs')->label('Sustainability')->formatStateUsing(fn($state) => str($state)->headline())->placeholder('—')->alignCenter(),

            'families_households' => fn() => TextColumn::make('families_households')->placeholder('—')->size('xs'),
            'individuals' => fn() => TextColumn::make('individuals')->placeholder('—')->size('xs'),
            'boys' => fn() => TextColumn::make('boys')->placeholder('—')->alignCenter()->size('xs'),
            'girls' => fn() => TextColumn::make('girls')->placeholder('—')->alignCenter()->size('xs'),
            'total_children' => fn() => TextColumn::make('total_children')->placeholder('—')->alignCenter()->size('xs'),
            'adult_male' => fn() => TextColumn::make('adult_male')->placeholder('—')->alignCenter()->size('xs'),
            'adult_female' => fn() => TextColumn::make('adult_female')->placeholder('—')->alignCenter()->size('xs'),
            'total_adults' => fn() => TextColumn::make('total_adults')->placeholder('—')->alignCenter()->size('xs'),
            'elderly_male' => fn() => TextColumn::make('elderly_male')->placeholder('—')->alignCenter()->size('xs'),
            'elderly_female' => fn() => TextColumn::make('elderly_female')->placeholder('—')->alignCenter()->size('xs'),
            'total_elderly' => fn() => TextColumn::make('total_elderly')->placeholder('—')->alignCenter()->size('xs'),
            'disabled_male' => fn() => TextColumn::make('disabled_male')->label('PWSN Male')->placeholder('—')->alignCenter()->size('xs'),
            'disabled_female' => fn() => TextColumn::make('disabled_female')->label('PWSN Female')->placeholder('—')->alignCenter()->size('xs'),
            'total_disabled' => fn() => TextColumn::make('total_disabled')->label('Total PWSN')->placeholder('—')->alignCenter()->size('xs'),

            'meat_protein' => fn() => TextColumn::make('meat_protein')->label('Meat Protein')->placeholder('—')->alignCenter()->size('xs'),
            'food_parcel' => fn() => TextColumn::make('food_parcel')->label('Food Parcel')->placeholder('—')->alignCenter()->size('xs'),
            'calories' => fn() => TextColumn::make('calories')->placeholder('—')->alignCenter()->size('xs'),
            'meals' => fn() => TextColumn::make('meals')->placeholder('—')->size('xs'),
            'wells' => fn() => TextColumn::make('wells')->placeholder('—')->size('xs'),
            'water_truck' => fn() => TextColumn::make('water_truck')->placeholder('—')->alignCenter()->size('xs'),
            'water_bottles' => fn() => TextColumn::make('water_bottles')->placeholder('—')->alignCenter()->size('xs'),
            'liters' => fn() => TextColumn::make('liters')->placeholder('—')->size('xs'),
            'consultations' => fn() => TextColumn::make('consultations')->placeholder('—')->alignCenter()->size('xs'),
            'surgeries' => fn() => TextColumn::make('surgeries')->placeholder('—')->alignCenter()->size('xs'),
            'trainees' => fn() => TextColumn::make('trainees')->placeholder('—')->alignCenter()->size('xs'),
            'shelter' => fn() => TextColumn::make('shelter')->placeholder('—')->size('xs'),
            'mothers_and_newborns' => fn() => TextColumn::make('mothers_and_newborns')->placeholder('—')->alignCenter()->size('xs'),
            'shelter_displaced' => fn() => TextColumn::make('shelter_displaced')->label('IDPs & Refugees')->placeholder('—')->alignCenter()->size('xs'),
            'orphans' => fn() => TextColumn::make('orphans')->placeholder('—')->size('xs'),
            'animals' => fn() => TextColumn::make('animals')->placeholder('—')->size('xs'),
            'masjid' => fn() => TextColumn::make('masjid')->placeholder('—')->size('xs'),
            'total_beneficiaries' => fn() => TextColumn::make('total_beneficiaries')->label('Total Beneficiaries')->placeholder('—')->size('xs'),

            'documents_link' => fn() => TextColumn::make('documents_link')->size('xs')->placeholder('—')->limit(30),
            'media_link' => fn() => TextColumn::make('media_link')->size('xs')->placeholder('—')->limit(30),
            'air_link' => fn() => TextColumn::make('air_link')->size('xs')->placeholder('—')->limit(30),
            'program_report_link' => fn() => TextColumn::make('program_report_link')->size('xs')->placeholder('—')->limit(30),
            'notes' => fn() => TextColumn::make('notes')->placeholder('—')->limit(30)->size('xs'),
        ];

        $columns = [];
        foreach ($this->getSelectedColumns() as $key) {
            if (isset($allPossibleColumns[$key])) {
                $columns[] = $allPossibleColumns[$key](); // only the selected columns are ever built
            }
        }

        return array_filter($columns);
    }

    public function render()
    {
        return view('crs.livewire.report-window-card');
    }
}

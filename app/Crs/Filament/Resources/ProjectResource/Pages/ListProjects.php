<?php

namespace App\Crs\Filament\Resources\ProjectResource\Pages;

use App\Crs\Enums\ProjectStatus;
use App\Crs\Filament\Resources\ProjectResource;
use App\Crs\Filament\Resources\ProjectResource\Widgets\ProjectOverview;
use App\Crs\Filament\Support\Pages\Concerns\PartiallyRendersListTabs;
use App\Crs\Filament\Support\Pages\Concerns\RendersWindowCards;
use App\Crs\Filament\Traits\HasCustomBreadcrumbs;
use App\Crs\Helpers\CountryHelper;
use App\Crs\Imports\ProjectsImport;
use App\Crs\Models\Project;
use Filament\Actions;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\ImportAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Livewire\Partials\PartialsComponentHook;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Maatwebsite\Excel\Facades\Excel;

class ListProjects extends ListRecords
{
    use HasCustomBreadcrumbs;
    use PartiallyRendersListTabs;
    use RendersWindowCards;
    protected static string $resource = ProjectResource::class;

    public ?string $fromDate = null;
    public ?string $toDate = null;

    #[Locked]
    public bool $exploreFiltersReady = false;

    public function getTableFiltersForm(): Schema
    {
        return parent::getTableFiltersForm()->view('crs.filament.components.explore-project-filters');
    }

    public function loadExploreFilters(): void
    {
        if ($this->exploreFiltersReady) {
            $this->skipRender();

            return;
        }

        $this->exploreFiltersReady = true;
        app(PartialsComponentHook::class)->renderPartial($this, fn (): array => [
            'explore-project-filters' => $this->getTableFiltersForm()->render(),
        ]);
    }

    protected function hasActionBarBulkActions(): bool
    {
        return true;
    }

    public function getHeading(): string
    {
        return 'Explore Projects';
    }

    public function getSubheading(): ?string
    {
        return 'Track ongoing operations and project workflows';
    }

    public function getBreadcrumb(): ?string
    {
        return 'Explore Projects';
    }

    protected function getListTabsLayout(): string
    {
        return 'program-list-tabs';
    }

    public function table(Table $table): Table
    {
        return parent::table($table)->extraAttributes(['wire:key' => 'explore-programs-table'], merge: true);
    }

    protected function getTableQuery(): Builder
    {
        $query = parent::getTableQuery()
            ->with([
                'category',
                // 'subCategory',// 'childCategory',// 'partner',// 'goals',// 'beneficiaryTypes',
                // 'donationCategory',
                // 'donationSubCategory',
                // 'donationChildCategory',
            ])
            ->where(function (Builder $query) {
                $query->where('status', '!=', ProjectStatus::Draft)
                    ->orWhereNull('status');
            });

        // // Opened from a notification: show only the program whose discussion is open
        // if ($this->focusProgramId !== null) {
        //     return $query->whereKey($this->focusProgramId);
        // }

        // Hide records if no search, no table filters, and no custom dates are set
        $hasActiveTab = filled($this->activeTab) && $this->activeTab !== 'all';

        // Hide records if no active tab, no search, and no table filters are set
        if (!$hasActiveTab && !$this->hasActiveSearchOrFilters()) {
            return $query->whereKey(-1);
        }

        return $query;
    }


    public function getTabs(): array
    {
        $counts = fn (): array => once(static fn (): array => Project::exploreTabCounts());

        $tabs = [
            'all' => Tab::make('Default View')
                ->icon('heroicon-m-list-bullet'),

            'recent' => Tab::make('Recent Projects')
                ->icon('heroicon-m-clock')
                ->badge(fn (): int => $counts()['recent'])
                ->badgeColor('success')
                ->modifyQueryUsing(
                    fn(Builder $query) =>
                        $query->where('created_at', '>=', now()->subDays(7))
                            ->reorder()
                            ->orderBy('created_at', 'desc')
                ),

            'ongoing' => Tab::make('Ongoing Projects')
                ->icon('heroicon-m-play-circle')
                ->badge(fn (): int => $counts()['ongoing'])
                ->badgeColor('warning')
                ->modifyQueryUsing(fn(Builder $query) => $query->where('status', ProjectStatus::Ongoing)),

            'pre_approval' => Tab::make('Pre-approval Projects')
                ->icon('heroicon-m-document-check')
                ->badge(fn (): int => $counts()['pre_approval'])
                ->badgeColor('info')
                ->modifyQueryUsing(fn(Builder $query) => $query->where('status', ProjectStatus::PreApproval)),
        ];

        if ($this->focusProgramId !== null) {
            $title = Project::query()->whereKey($this->focusProgramId)->value('title') ?: 'Project';

            $tabs = [
                'focused' => Tab::make(Str::limit($title, 28))
                    ->icon('heroicon-m-eye')
                    ->modifyQueryUsing(fn(Builder $query) => $query->whereKey($this->focusProgramId)),
            ] + $tabs;
        }

        return $tabs;
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return $this->focusProgramId !== null ? 'focused' : parent::getDefaultActiveTab();
    }

    public function hasActiveSearchOrFilters(): bool
    {
        if (filled($this->getTableSearch()) || collect($this->tableColumnSearches)->contains(fn ($search): bool => filled($search))) {
            return true;
        }

        // 2. Check custom date inputs
        if (filled($this->fromDate) || filled($this->toDate)) {
            return true;
        }

        // 3. Check table filters state array
        if (!empty($this->tableFilters)) {
            return collect($this->tableFilters)
                ->flatten()
                ->filter(fn($value) => filled($value) && $value !== false)
                ->isNotEmpty();
        }

        return false;
    }

    public function canResetSearchAndFilters(): bool
    {
        return $this->hasActiveSearchOrFilters()
            || (filled($this->activeTab) && $this->activeTab !== 'all');
    }

    public function resetSearchAndFilters(): void
    {
        $this->fromDate = null;
        $this->toDate = null;
        $this->focusProgramId = null;
        unset($this->cachedTabs);

        $this->activeTab = 'all';
        $this->updatedActiveTab();
        $this->removeTableFilters();
    }


    protected function getHeaderWidgets(): array
    {
        return [
            // ProjectOverview::class,
        ];
    }

    // Leave empty so top header actions move down to the table
    // protected function getHeaderActions(): array
    // {
    //     return [


    //         Action::make('importProjects')
    //             ->label('Import Excel')
    //             ->icon('heroicon-o-arrow-up-tray')
    //             // ->color('success')
    //             ->modalWidth('3xl')
    //             // The import can create projects and overwrite ANY project (incl. status and
    //             // financials), so it is limited to Admin / Super Admin (BUG-046).
    //             ->visible(fn(): bool => auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false)
    //             ->authorize(fn(): bool => auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false)
    //             ->form([
    //                 FileUpload::make('attachment')
    //                     ->label('Upload Excel File (.xlsx / .csv)')
    //                     ->acceptedFileTypes([
    //                         'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    //                         'application/vnd.ms-excel',
    //                         'text/csv',
    //                     ])
    //                     ->required(),
    //                 Action::make('downloadTemplate')
    //                     ->label('Download Excel Template')
    //                     ->icon('heroicon-o-arrow-down-tray')
    //                     ->visible(fn(): bool => auth()->user()?->can('Download:ProgramImportTemplate') ?? false)
    //                     ->action(function () {
    //                         $path = storage_path('app/templates/programs_import_template.xlsx');

    //                         if (!file_exists($path)) {
    //                             Notification::make()
    //                                 ->title('Template file not found')
    //                                 ->body('The template file is missing. Please contact support.')
    //                                 ->danger()
    //                                 ->send();
    //                             return;
    //                         }

    //                         return response()->download($path, 'Programs_Import_Template.xlsx');
    //                     })
    //                 // ->openUrlInNewTab()
    //                 ,
    //             ])
    //             ->action(function (array $data) {
    //                 $filePath = Storage::disk('public')->path($data['attachment']);
    //                 $import = new ProjectsImport();

    //                 @set_time_limit(600);

    //                 try {
    //                     Excel::import($import, $filePath);
    //                 } catch (\Throwable $e) {
    //                     report($e);
    //                     Notification::make()
    //                         ->title('Could not read the file')
    //                         ->body(\Illuminate\Support\Str::limit($e->getMessage(), 200))
    //                         ->danger()
    //                         ->persistent()
    //                         ->send();

    //                     return;
    //                 } finally {
    //                     Storage::disk('public')->delete($data['attachment']);
    //                 }

    //                 if ($import->errors || $import->warnings) {
    //                     logger()->warning('Projects import finished with notes', [
    //                         'user' => auth()->id(),
    //                         'errors' => $import->errors,
    //                         'warnings' => $import->warnings,
    //                     ]);
    //                 }

    //                 $lines = array_map('e', array_slice($import->errors, 0, 10));
    //                 if (count($import->errors) > 10) {
    //                     $lines[] = '… and ' . (count($import->errors) - 10) . ' more (see storage/logs/laravel.log).';
    //                 }
    //                 if ($import->warnings) {
    //                     // Show the first notes in the notification (new partners, fuzzy matches,
    //                     // contradicting totals...) so the user can check them (BUG-051).
    //                     $lines[] = '<b>Please check:</b>';
    //                     foreach (array_slice($import->warnings, 0, 5) as $warning) {
    //                         $lines[] = e($warning);
    //                     }
    //                     if (count($import->warnings) > 5) {
    //                         $lines[] = '… and ' . (count($import->warnings) - 5) . ' more notes (see storage/logs/laravel.log).';
    //                     }
    //                 }

    //                 Notification::make()
    //                     ->title($import->errors ? 'Import finished with errors' : 'Projects imported successfully')
    //                     ->body(new \Illuminate\Support\HtmlString(e($import->summary()) . ($lines ? '<br><br>' . implode('<br>', $lines) : '')))
    //                     ->color($import->errors ? 'warning' : 'success')
    //                     ->icon($import->errors ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-check-circle')
    //                     ->persistent((bool) ($import->errors || $import->warnings))
    //                     ->send();
    //             }),
    //     ];
    // }


    public array $openProgramWindows = [];
    /** Set when the page is opened from a notification / deep link */
    public ?int $focusProgramId = null;

    public function mount(): void
    {
        parent::mount();

        if (
            request()->has('openProgram')
            && !request()->has('window_tab')
            && request()->string('tab')->toString() === 'discussion'
        ) {
            $query = request()->except('tab');
            $query['window_tab'] = 'discussion';

            $this->redirect(url()->current() . '?' . http_build_query($query), navigate: false);

            return;
        }
        $openProgram = request()->integer('openProgram');
        $tab = request()->string('window_tab')->toString()
            ?: (request()->string('tab')->toString() === 'discussion' ? 'discussion' : 'overview');
        $comment = request()->integer('comment') ?: null;

        if ($openProgram > 0) {
            $project = \App\Crs\Models\Project::select('id', 'title')->find($openProgram);
            if ($project) {
                $windowId = 'program-' . $openProgram;
                $this->focusProgramId = $project->id;
                $this->activeTab = 'focused';
                $this->openProgramWindows[$windowId] = [
                    'id' => $windowId,
                    'programId' => $openProgram,
                    'title' => $project->title ?? 'Project View',
                    'index' => 0,
                    'initialTab' => $tab === 'discussion' ? 'discussion' : 'overview',
                    'focusCommentId' => $comment,
                ];
            }
        }
    }

    public function openProgramWindow(int $programId): void
    {
        if (count($this->openProgramWindows) >= 4) {
            Notification::make()
                ->title('Maximum View Windows Reached')
                ->body('You can open a maximum of 4 project windows at the same time.')
                ->warning()
                ->send();
            return;
        }

        $project = \App\Crs\Models\Project::select('id', 'title')->find($programId);
        $windowId = 'program-' . Str::random(8);

        $this->openProgramWindows[$windowId] = [
            'id' => $windowId,
            'programId' => $programId,
            'title' => $project?->title ?? 'Project View',
            'index' => count($this->openProgramWindows),
            'initialTab' => 'overview',
            'focusCommentId' => null,
        ];

        $this->renderWindowCards();

        // Notification::make()->title('Program view opened successfully')->success()->send();
    }

    // Inside ListProjects.php
    public function openMultipleProgramWindows(array $programIds): void
    {
        $programIds = array_slice(array_unique($programIds), 0, 4);
        $titles = \App\Crs\Models\Project::query()->whereKey($programIds)->pluck('title', 'id');
        $currentOpenCount = count($this->openProgramWindows) + count($this->openReportWindows ?? []);

        foreach ($programIds as $programId) {
            $windowId = 'program-' . $programId;

            // Skip if already open
            if (isset($this->openProgramWindows[$windowId])) {
                continue;
            }

            // Enforce the 4-window system limit
            if ($currentOpenCount >= 4) {
                Notification::make()
                    ->title('Maximum Windows Reached')
                    ->body('You can only have a maximum of 4 windows open at the same time.')
                    ->warning()
                    ->send();
                break;
            }

            if (! $titles->has($programId)) {
                continue;
            }

            // Calculate current index for positioning offset
            $index = count($this->openProgramWindows);

            $this->openProgramWindows[$windowId] = [
                'id' => $windowId,
                'programId' => $programId,
                'title' => $titles[$programId] ?? 'Project View',
                'index' => $index,
                'initialTab' => 'overview',
                'focusCommentId' => null,
            ];

            $currentOpenCount++;
        }

        $this->renderWindowCards();

        // Notification::make()
        //     ->title('Windows opened successfully')
        //     ->success()
        //     ->send();
    }

    #[On('close-window')]
    public function closeProgramWindow(string $windowId): void
    {
        unset($this->openProgramWindows[$windowId]);
        $this->renderWindowCards();
        // Notification::make()
        //     ->title('Program window closed')
        //     ->info()
        //     ->send();
    }

    #[On('close-all-windows')]
    public function closeAllProgramWindows(): void
    {
        $count = count($this->openProgramWindows);

        $this->openProgramWindows = [];
        $this->renderWindowCards();

        if ($count > 0) {
            Notification::make()
                ->title('All project windows closed')
                ->body($count === 1 ? '1 window was closed.' : "{$count} windows were closed.")
                ->when($count > 1, fn (Notification $notification): Notification => $notification->seconds(2))
                ->info()
                ->send();
        }
    }


    // public function getFooter(): View|null
    // {
    //     return view('crs.filament.report-history.footer', [
    //         'openReportWindows' => $this->openReportWindows,
    //     ]);
    // }

    public function getFooter(): View|null
    {
        return view('crs.filament.projects.list-footer', [
            'openProgramWindows' => $this->openProgramWindows,
        ]);
    }

    protected function windowCardsView(): View
    {
        return view('crs.filament.windows.program-cards', ['openProgramWindows' => $this->openProgramWindows]);
    }

}

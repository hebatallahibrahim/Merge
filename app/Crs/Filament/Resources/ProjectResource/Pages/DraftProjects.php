<?php

namespace App\Crs\Filament\Resources\ProjectResource\Pages;

use App\Crs\Enums\ProjectStatus;
use App\Crs\Exports\ProjectExportColumns;
use App\Crs\Filament\Resources\ProjectResource;
use App\Crs\Filament\Support\ActionBars\Presets\PageLinkAction;
use App\Crs\Filament\Support\ActionBars\ResourceActionBar;
use App\Crs\Filament\Support\ActionBars\StickyBulkActionGroup;
use App\Crs\Filament\Support\Pages\Concerns\HasPageChrome;
use App\Crs\Filament\Traits\HasCustomBreadcrumbs;
use App\Crs\Imports\ProjectsImport;
use App\Crs\Models\Project;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Panel\Concerns\HasBreadcrumbs;
use Filament\Resources\Pages\ManageRecords;
use Filament\Resources\Pages\Page;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Maatwebsite\Excel\Excel as MaatwebsiteExcel;
use Maatwebsite\Excel\Facades\Excel;
use pxlrbt\FilamentExcel\Exports\ExcelExport;

class DraftProjects extends ManageRecords
{
    use HasPageChrome;
    use HasCustomBreadcrumbs;
    protected static string $resource = ProjectResource::class;
    // protected static ?string $title = '';

    protected static ?string $navigationLabel = 'Draft';

    protected static ?string $breadcrumb = 'Drafts';

    public ?string $fromDate = null;
    public ?string $toDate = null;

    protected ?string $heading = 'Drafts';

    protected ?string $subheading = 'Manage non-saved or incomplete program records before publishing them live.';

    protected function hasActionBarBulkActions(): bool
    {
        return true;
    }

    protected function actionBar(): ?ResourceActionBar
    {
        return ResourceActionBar::make()
            ->create(ProjectResource::class)
            ->add(PageLinkAction::make('backToPrograms', ProjectResource::class, 'Back to Programs', 'heroicon-o-arrow-left'));
    }

    /**
     * Drafts are work in progress of the people who create projects (BUG-041):
     * read-only roles (Auditor, Reporter, Compliance) do not see this page.
     */
    public static function canAccess(array $parameters = []): bool
    {
        return (auth()->user()?->can('create', Project::class) ?? false) && parent::canAccess($parameters);
    }

    protected function getTableQuery(): Builder
    {
        return Project::query()
            ->where('status', ProjectStatus::Draft)
            ->addSelect([
                'has_impact_rows' => DB::table('nationality_project')
                    ->selectRaw('1')
                    ->whereColumn('nationality_project.project_id', 'crs_projects.id')
                    ->limit(1),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(function (): string {
                if (! $this->getTable()->isLoaded()) {
                    return 'Program Drafts';
                }

                $this->getTableRecords();

                return 'Program Drafts (' . $this->getAllTableRecordsCount() . ')';
            })
            ->headerActions([

            ])
            ->columns([
                Split::make([
                    // 1. Left Section: Initials Avatar + Title & Subtitle + Right Vertical Divider
                    ViewColumn::make('project_info')
                        ->view('crs.filament.tables.project-draft.project-info')
                        ->grow(false),

                    ViewColumn::make('progress_info')
                        ->view('crs.filament.tables.project-draft.progress-info'),
                ]),
            ])
            ->actions([
                Action::make('continue')
                    ->label('Continue')
                    ->icon('heroicon-m-arrow-right')
                    ->iconPosition('after')
                    ->button()
                    ->extraAttributes([
                        'class' => 'bg-amber-50 text-amber-800 hover:bg-amber-100 border-0 font-semibold shadow-none py-2 px-4 rounded-lg',
                    ])
                    ->url(fn($record) => ProjectResource::getUrl('edit', ['record' => $record]))
                    ->visible(fn($record): bool => ProjectResource::canEdit($record)),

                ActionGroup::make([
                    DeleteAction::make(),
                ]),


            ])


            ->paginated([10, 25, 50])
            ->defaultSort('created_at', 'desc')
            ->defaultPaginationPageOption(10)
            ->filters([])
            ->toolbarActions([
                StickyBulkActionGroup::make([
                    BulkAction::make('openInWindows')
                        ->label('Open in Windows')
                        ->icon('heroicon-o-window')
                        ->color('info')
                        ->visible(fn($livewire): bool => method_exists($livewire, 'openMultipleProgramWindows'))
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
        ;
    }

    // public static function actionBar(Page $page): ?ResourceActionBar
    // {
    //     return ResourceActionBar::make()
    //         ->create(static::class)                    // hidden on the create page / without permission
    //         ->add(
    //             Action::make('importProjects')
    //                 ->label('Import Excel')
    //                 ->icon('heroicon-o-arrow-up-tray')
    //                 // ->extraAttributes(
    //                 //     ['class' => 'fi-action-bar-divider-after'],
    //                 //     merge: true,
    //                 // )
    //                 // ->color('success')
    //                 ->modalWidth('3xl')
    //                 // The import can create projects and overwrite ANY project (incl. status and
    //                 // financials), so it is limited to Admin / Super Admin (BUG-046).
    //                 ->visible(fn(): bool => auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false)
    //                 ->authorize(fn(): bool => auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false)
    //                 ->form([
    //                     FileUpload::make('attachment')
    //                         ->label('Upload Excel File (.xlsx / .csv)')
    //                         ->acceptedFileTypes([
    //                             'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    //                             'application/vnd.ms-excel',
    //                             'text/csv',
    //                         ])
    //                         ->required(),
    //                     Action::make('downloadTemplate')
    //                         ->label('Download Excel Template')
    //                         ->icon('heroicon-o-arrow-down-tray')
    //                         ->visible(fn(): bool => auth()->user()?->can('Download:ProgramImportTemplate') ?? false)
    //                         ->action(function () {
    //                             $path = storage_path('app/templates/programs_import_template.xlsx');

    //                             if (!file_exists($path)) {
    //                                 Notification::make()
    //                                     ->title('Template file not found')
    //                                     ->body('The template file is missing. Please contact support.')
    //                                     ->danger()
    //                                     ->send();
    //                                 return;
    //                             }

    //                             return response()->download($path, 'Programs_Import_Template.xlsx');
    //                         })
    //                     // ->openUrlInNewTab()
    //                     ,
    //                 ])
    //                 ->action(function (array $data) {
    //                     $filePath = Storage::disk('public')->path($data['attachment']);
    //                     $import = new ProjectsImport();

    //                     @set_time_limit(600);

    //                     try {
    //                         Excel::import($import, $filePath);
    //                     } catch (\Throwable $e) {
    //                         report($e);
    //                         Notification::make()
    //                             ->title('Could not read the file')
    //                             ->body(\Illuminate\Support\Str::limit($e->getMessage(), 200))
    //                             ->danger()
    //                             ->persistent()
    //                             ->send();

    //                         return;
    //                     } finally {
    //                         Storage::disk('public')->delete($data['attachment']);
    //                     }

    //                     if ($import->errors || $import->warnings) {
    //                         logger()->warning('Projects import finished with notes', [
    //                             'user' => auth()->id(),
    //                             'errors' => $import->errors,
    //                             'warnings' => $import->warnings,
    //                         ]);
    //                     }

    //                     $lines = array_map('e', array_slice($import->errors, 0, 10));
    //                     if (count($import->errors) > 10) {
    //                         $lines[] = '… and ' . (count($import->errors) - 10) . ' more (see storage/logs/laravel.log).';
    //                     }
    //                     if ($import->warnings) {
    //                         // Show the first notes in the notification (new partners, fuzzy matches,
    //                         // contradicting totals...) so the user can check them (BUG-051).
    //                         $lines[] = '<b>Please check:</b>';
    //                         foreach (array_slice($import->warnings, 0, 5) as $warning) {
    //                             $lines[] = e($warning);
    //                         }
    //                         if (count($import->warnings) > 5) {
    //                             $lines[] = '… and ' . (count($import->warnings) - 5) . ' more notes (see storage/logs/laravel.log).';
    //                         }
    //                     }

    //                     Notification::make()
    //                         ->title($import->errors ? 'Import finished with errors' : 'Projects imported successfully')
    //                         ->body(new \Illuminate\Support\HtmlString(e($import->summary()) . ($lines ? '<br><br>' . implode('<br>', $lines) : '')))
    //                         ->color($import->errors ? 'warning' : 'success')
    //                         ->icon($import->errors ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-check-circle')
    //                         ->persistent((bool) ($import->errors || $import->warnings))
    //                         ->send();
    //                 }),
    //         )
    //         // // any native Filament Action or ActionGroup
    //         ->add(
    //             \pxlrbt\FilamentExcel\Actions\ExportAction::make('export')
    //                 ->label('Export Data')
    //                 ->icon('heroicon-o-document-arrow-down')
    //                 ->extraAttributes(
    //                     ['class' => 'fi-action-bar-divider-after'],
    //                     merge: true,
    //                 )
    //                 // ->color('warning')
    //                 // ->extraAttributes([
    //                 //     'class' => 'custom-csv-header-btn'
    //                 // ])
    //                 ->visible(fn(): bool => auth()->user()?->can('View:ProjectsReport') ?? false)
    //                 ->disabled(function ($livewire): bool {
    //                     $hasSearchOrFilters = method_exists($livewire, 'hasActiveSearchOrFilters') && $livewire->hasActiveSearchOrFilters();
    //                     $hasActiveTab = property_exists($livewire, 'activeTab') && $livewire->activeTab !== 'all';

    //                     // Disable if neither search/filters nor a specific tab is active
    //                     return !$hasSearchOrFilters && !$hasActiveTab;
    //                 })
    //                 ->tooltip(function ($livewire): ?string {
    //                     $hasSearchOrFilters = method_exists($livewire, 'hasActiveSearchOrFilters') && $livewire->hasActiveSearchOrFilters();
    //                     $hasActiveTab = property_exists($livewire, 'activeTab') && $livewire->activeTab !== 'all';

    //                     if (!$hasSearchOrFilters && !$hasActiveTab) {
    //                         return 'Search, apply a filter, or select a tab first';
    //                     }

    //                     return null;
    //                 })
    //                 ->before(function ($livewire, Action $action) {
    //                     // Check if filtered dataset has 0 matching records
    //                     if ($livewire->getFilteredTableQuery()->count() === 0) {
    //                         Notification::make()
    //                             ->title('No Data to Export')
    //                             ->body('There are no programs matching your filter criteria to export.')
    //                             ->danger()
    //                             ->send();

    //                         // Stop the action and prevent generating/downloading the file
    //                         $action->halt();
    //                     }
    //                 })
    //                 ->exports([
    //                     ExcelExport::make('excel')
    //                         ->label('Excel (.xlsx)')
    //                         ->modifyQueryUsing(
    //                             fn($query, $livewire) =>
    //                                 $livewire->getFilteredTableQuery()
    //                                     // ->with('nationalities')
    //                                     ->reorder()
    //                                     ->orderByRaw('start_date IS NULL ASC, start_date ASC')
    //                         )
    //                         ->withColumns(ProjectExportColumns::make())
    //                         ->withFilename('programs-data' . '-' . now()->format('Y-m-d-H-i'))
    //                         ->withWriterType(MaatwebsiteExcel::XLSX),
    //                 ]),
    //         )
    //         ->add(/* your Form Settings Action     */);
    // }
}

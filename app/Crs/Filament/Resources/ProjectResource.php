<?php

namespace App\Crs\Filament\Resources;

use App\Crs\Exports\ProjectExportColumns;
use App\Crs\Filament\Resources\ProjectResource\Pages\CreateProject;
use App\Crs\Filament\Resources\ProjectResource\Pages\DeletedProjects;
use App\Crs\Filament\Resources\ProjectResource\Pages\DraftProjects;
use App\Crs\Filament\Resources\ProjectResource\Pages\EditProject;
use App\Crs\Filament\Resources\ProjectResource\Pages\ListProjects;
use App\Crs\Filament\Resources\ProjectResource\Schemas\ProjectForm;
use App\Crs\Filament\Resources\ProjectResource\Tables\ProjectTable;
use App\Crs\Filament\Support\ActionBars\ResourceActionBar;
use Maatwebsite\Excel\Excel as MaatwebsiteExcel;
use App\Crs\Imports\ProjectsImport;
use App\Crs\Models\Project;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use pxlrbt\FilamentExcel\Exports\ExcelExport;


class ProjectResource extends Resource
{

    protected static ?string $model = Project::class;

    protected static string|\UnitEnum|null $navigationGroup = 'MAIN';
    protected static ?int $navigationSort = 2;
    protected static ?string $pluralModelLabel = 'Programs';

    // Global search (top bar): find a program by its code, name, submittable code or serial.
    protected static ?string $recordTitleAttribute = 'title';

    // 3. Defines the singular label (e.g., "New Program", "Edit Program")
    public static function getModelLabel(): string
    {
        return 'Program';
    }

    // 4. Defines the plural label (e.g., "Programs" table header, breadcrumbs)
    public static function getPluralModelLabel(): string
    {
        return 'Programs';
    }
    public static function getGloballySearchableAttributes(): array
    {
        return ['project_code', 'title', 'sub_code', 'serial_no'];
    }

    public static function getGlobalSearchResultTitle(\Illuminate\Database\Eloquent\Model $record): string
    {
        return trim(($record->project_code ? $record->project_code . ' · ' : '') . $record->title);
    }

    public static function getGlobalSearchResultDetails(\Illuminate\Database\Eloquent\Model $record): array
    {
        return array_filter([
            'Serial No.' => $record->serial_no,
            'Status' => $record->status?->getLabel(),
        ]);
    }

    // public static function shouldRegisterNavigation(): bool
    // {
    //     return true;
    // }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('ViewAny:Project') ?? false;
    }


    public static function form(Schema $schema): Schema
    {
        return ProjectForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProjectTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProjects::route('/'),
            'drafts' => DraftProjects::route('/drafts'),
            'deleted' => DeletedProjects::route('/deleted'),
            'create' => CreateProject::route('/create'),
            'edit' => EditProject::route('/{record}/edit'),
        ];
    }

    public static function getNavigationItems(): array
    {
        return [
            NavigationItem::make('Programs')
                ->group(static::getNavigationGroup())
                ->icon('heroicon-o-rectangle-stack')
                ->activeIcon('heroicon-s-rectangle-stack')
                ->isActiveWhen(fn(): bool => request()->routeIs(static::getRouteBaseName() . '.*'))
                ->visible(fn(): bool => auth()->user()?->can('viewAny', static::getModel()) ?? false)
                ->url(static::getUrl('index')),

            NavigationItem::make('Explore Programs')
                ->group(static::getNavigationGroup())
                ->parentItem('Programs')
                // ->icon('heroicon-o-plus-circle')
                ->isActiveWhen(fn(): bool => request()->routeIs(static::getRouteBaseName() . '.index'))
                ->visible(fn(): bool => auth()->user()?->can('viewAny', static::getModel()) ?? false)
                ->url(static::getUrl('index')),

            NavigationItem::make('Add New Program')
                ->group(static::getNavigationGroup())
                ->parentItem('Programs')
                // ->icon('heroicon-o-plus-circle')
                ->isActiveWhen(fn(): bool => request()->routeIs(static::getRouteBaseName() . '.create'))
                ->url(static::getUrl('create'))
                ->visible(fn(): bool => auth()->user()?->can('create', static::getModel()) ?? false)
            ,

            NavigationItem::make('Drafts')
                ->group(static::getNavigationGroup())
                ->parentItem('Programs')
                // ->icon('heroicon-o-document-text')
                ->isActiveWhen(fn(): bool => request()->routeIs(static::getRouteBaseName() . '.drafts'))
                ->url(static::getUrl('drafts'))
                ->visible(fn(): bool => auth()->user()?->can('create', static::getModel()) ?? false)
            ,

            NavigationItem::make('Deleted Programs')
                ->group(static::getNavigationGroup())
                ->parentItem('Programs')
                // ->icon('heroicon-o-trash')
                ->isActiveWhen(fn(): bool => request()->routeIs(static::getRouteBaseName() . '.deleted'))
                ->url(static::getUrl('deleted'))
                ->visible(fn(): bool => auth()->user()?->can('deleteAny', static::getModel()) ?? false)
            ,
        ];
    }



    public static function actionBar(Page $page): ?ResourceActionBar
    {
        if (! $page instanceof ListProjects) {
            return null;
        }

        return static::newProgramActionBar()
            ->add(static::importAction())
            // // any native Filament Action or ActionGroup
            ->add(
                \pxlrbt\FilamentExcel\Actions\ExportAction::make('export')
                    ->label('Export Data')
                    ->icon('heroicon-o-document-arrow-down')
                    ->extraAttributes(
                        ['class' => 'fi-action-bar-divider-after'],
                        merge: true,
                    )
                    // ->color('warning')
                    // ->extraAttributes([
                    //     'class' => 'custom-csv-header-btn'
                    // ])
                    ->visible(fn(): bool => auth()->user()?->can('View:ProjectsReport') ?? false)
                    ->disabled(function ($livewire): bool {
                        $hasSearchOrFilters = method_exists($livewire, 'hasActiveSearchOrFilters') && $livewire->hasActiveSearchOrFilters();
                        $hasActiveTab = property_exists($livewire, 'activeTab') && $livewire->activeTab !== 'all';

                        // Disable if neither search/filters nor a specific tab is active
                        return !$hasSearchOrFilters && !$hasActiveTab;
                    })
                    ->tooltip(function ($livewire): ?string {
                        $hasSearchOrFilters = method_exists($livewire, 'hasActiveSearchOrFilters') && $livewire->hasActiveSearchOrFilters();
                        $hasActiveTab = property_exists($livewire, 'activeTab') && $livewire->activeTab !== 'all';

                        if (!$hasSearchOrFilters && !$hasActiveTab) {
                            return 'Search, apply a filter, or select a tab first';
                        }

                        return null;
                    })
                    ->before(function ($livewire, Action $action) {
                        // Check if filtered dataset has 0 matching records
                        if (! $livewire->getFilteredTableQuery()?->exists()) {
                            Notification::make()
                                ->title('No Data to Export')
                                ->body('There are no programs matching your filter criteria to export.')
                                ->danger()
                                ->send();

                            // Stop the action and prevent generating/downloading the file
                            $action->halt();
                        }
                    })
                    ->exports([
                        ExcelExport::make('excel')
                            ->label('Excel (.xlsx)')
                            ->modifyQueryUsing(
                                fn($query, $livewire) =>
                                    $livewire->getFilteredTableQuery()
                                        // ->with('nationalities')
                                        ->reorder()
                                        ->orderByRaw('start_date IS NULL ASC, start_date ASC')
                            )
                            ->withColumns(ProjectExportColumns::make())
                            ->withFilename('programs-data' . '-' . now()->format('Y-m-d-H-i'))
                            ->withWriterType(MaatwebsiteExcel::XLSX),
                    ]),
            )
            ->add(
                Action::make('resetSearchAndFilters')
                    ->label('Reset Search & Filters')
                    ->icon('heroicon-o-arrow-path')
                    ->visible(fn (ListProjects $livewire): bool => $livewire->canResetSearchAndFilters())
                    ->action(fn (ListProjects $livewire) => $livewire->resetSearchAndFilters()),
            );
    }

    public static function newProgramActionBar(bool $openInNewTab = false): ResourceActionBar
    {
        return ResourceActionBar::make()->createMenu(static::class, [
            ResourceActionBar::describe(
                static::importAction('importProjectsFromMenu')->modalHeading('Import Excel'),
                'Import program data from an Excel file',
            ),
        ], openInNewTab: $openInNewTab);
    }

    private static function importAction(string $name = 'importProjects'): Action
    {
        return Action::make($name)
            ->label('Import Excel')
            ->icon('heroicon-o-arrow-up-tray')
            // ->extraAttributes(
            //     ['class' => 'fi-action-bar-divider-after'],
            //     merge: true,
            // )
            // ->color('success')
            ->modalWidth('3xl')
            // The import can create projects and overwrite ANY project (incl. status and
            // financials), so it is limited to Admin / Super Admin (BUG-046).
            ->visible(fn(): bool => auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false)
            ->authorize(fn(): bool => auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false)
            ->form([
                FileUpload::make('attachment')
                    ->label('Upload Excel File (.xlsx / .csv)')
                    ->acceptedFileTypes([
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        'application/vnd.ms-excel',
                        'text/csv',
                    ])
                    ->required(),
                Action::make('downloadTemplate')
                    ->label('Download Excel Template')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->visible(fn(): bool => auth()->user()?->can('Download:ProgramImportTemplate') ?? false)
                    ->action(function () {
                        $path = storage_path('app/templates/programs_import_template.xlsx');

                        if (!file_exists($path)) {
                            Notification::make()
                                ->title('Template file not found')
                                ->body('The template file is missing. Please contact support.')
                                ->danger()
                                ->send();
                            return;
                        }

                        return response()->download($path, 'Programs_Import_Template.xlsx');
                    })
                // ->openUrlInNewTab()
                ,
            ])
            ->action(function (array $data) {
                $filePath = Storage::disk('public')->path($data['attachment']);
                $import = new ProjectsImport();

                @set_time_limit(600);

                try {
                    Excel::import($import, $filePath);
                } catch (\Throwable $e) {
                    report($e);
                    Notification::make()
                        ->title('Could not read the file')
                        ->body(\Illuminate\Support\Str::limit($e->getMessage(), 200))
                        ->danger()
                        ->persistent()
                        ->send();

                    return;
                } finally {
                    Storage::disk('public')->delete($data['attachment']);
                }

                if ($import->errors || $import->warnings) {
                    logger()->warning('Projects import finished with notes', [
                        'user' => auth()->id(),
                        'errors' => $import->errors,
                        'warnings' => $import->warnings,
                    ]);
                }

                $lines = array_map('e', array_slice($import->errors, 0, 10));
                if (count($import->errors) > 10) {
                    $lines[] = '… and ' . (count($import->errors) - 10) . ' more (see storage/logs/laravel.log).';
                }
                if ($import->warnings) {
                    // Show the first notes in the notification (new partners, fuzzy matches,
                    // contradicting totals...) so the user can check them (BUG-051).
                    $lines[] = '<b>Please check:</b>';
                    foreach (array_slice($import->warnings, 0, 5) as $warning) {
                        $lines[] = e($warning);
                    }
                    if (count($import->warnings) > 5) {
                        $lines[] = '… and ' . (count($import->warnings) - 5) . ' more notes (see storage/logs/laravel.log).';
                    }
                }

                Notification::make()
                    ->title($import->errors ? 'Import finished with errors' : 'Projects imported successfully')
                    ->body(new \Illuminate\Support\HtmlString(e($import->summary()) . ($lines ? '<br><br>' . implode('<br>', $lines) : '')))
                    ->color($import->errors ? 'warning' : 'success')
                    ->icon($import->errors ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-check-circle')
                    ->persistent((bool) ($import->errors || $import->warnings))
                    ->send();
            });
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('super_admin');
    }
}

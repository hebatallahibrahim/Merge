<?php

namespace App\Crs\Filament\Resources;

use App\Crs\Exports\ProgramReportWorkbook;
use App\Crs\Filament\Resources\ProjectResource\Pages\CreateProject;
use App\Crs\Filament\Resources\ProjectResource\Pages\DeletedProjects;
use App\Crs\Filament\Resources\ProjectResource\Pages\DraftProjects;
use App\Crs\Filament\Resources\ProjectResource\Pages\EditProject;
use App\Crs\Filament\Resources\ProjectResource\Pages\ListProjects;
use App\Crs\Filament\Resources\ProjectResource\Schemas\ProjectForm;
use App\Crs\Filament\Resources\ProjectResource\Tables\ProjectTable;
use App\Crs\Filament\Support\ActionBars\ResourceActionBar;
use App\Crs\Imports\ProgramBulkEdit;
use App\Crs\Imports\ProgramImportReviewStore;
use App\Crs\Livewire\ProgramImportReview;
use App\Crs\Models\Project;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Support\Exceptions\Halt;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;


class ProjectResource extends Resource
{

    protected static ?string $model = Project::class;

    protected static string|\UnitEnum|null $navigationGroup = 'MAIN';
    protected static ?int $navigationSort = 2;
    protected static ?string $pluralModelLabel = 'Projects';

    // Global search (top bar): find a program by its code, name, submittable code or serial.
    protected static ?string $recordTitleAttribute = 'title';

    public static function canEditProgress(): bool
    {
        $user = auth()->user();

        return $user?->hasAnyRole(['super_admin', 'admin'])
            && $user->can('Edit:GeneralProgramInformation');
    }

    // 3. Defines the singular label (e.g., "New Program", "Edit Program")
    public static function getModelLabel(): string
    {
        return 'Project';
    }

    // 4. Defines the plural label (e.g., "Programs" table header, breadcrumbs)
    public static function getPluralModelLabel(): string
    {
        return 'Projects';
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
            NavigationItem::make('Projects')
                ->group(static::getNavigationGroup())
                ->icon('heroicon-o-rectangle-stack')
                ->activeIcon('heroicon-s-rectangle-stack')
                ->isActiveWhen(fn(): bool => request()->routeIs(static::getRouteBaseName() . '.*'))
                ->visible(fn(): bool => auth()->user()?->can('viewAny', static::getModel()) ?? false)
                ->url(static::getUrl('index')),

            NavigationItem::make('Explore Projects')
                ->group(static::getNavigationGroup())
                ->parentItem('Projects')
                // ->icon('heroicon-o-plus-circle')
                ->isActiveWhen(fn(): bool => request()->routeIs(static::getRouteBaseName() . '.index'))
                ->visible(fn(): bool => auth()->user()?->can('viewAny', static::getModel()) ?? false)
                ->url(static::getUrl('index')),

            NavigationItem::make('Add New Project')
                ->group(static::getNavigationGroup())
                ->parentItem('Projects')
                // ->icon('heroicon-o-plus-circle')
                ->isActiveWhen(fn(): bool => request()->routeIs(static::getRouteBaseName() . '.create'))
                ->url(static::getUrl('create'))
                ->visible(fn(): bool => auth()->user()?->can('create', static::getModel()) ?? false)
            ,

            NavigationItem::make('Drafts')
                ->group(static::getNavigationGroup())
                ->parentItem('Projects')
                // ->icon('heroicon-o-document-text')
                ->isActiveWhen(fn(): bool => request()->routeIs(static::getRouteBaseName() . '.drafts'))
                ->url(static::getUrl('drafts'))
                ->visible(fn(): bool => auth()->user()?->can('create', static::getModel()) ?? false)
            ,

            NavigationItem::make('Deleted Projects')
                ->group(static::getNavigationGroup())
                ->parentItem('Projects')
                // ->icon('heroicon-o-trash')
                ->isActiveWhen(fn(): bool => request()->routeIs(static::getRouteBaseName() . '.deleted'))
                ->url(static::getUrl('deleted'))
                ->visible(fn(): bool => auth()->user()?->can('deleteAny', static::getModel()) ?? false)
            ,
        ];
    }



    public static function actionBar(Page $page): ?ResourceActionBar
    {
        if (!$page instanceof ListProjects) {
            return null;
        }

        return static::newProgramActionBar()
            ->add(static::importAction())
            ->add(static::downloadTemplateAction()->extraAttributes(['class' => 'fi-action-bar-divider-after'], merge: true))
            ->add(static::exportForEditingAction(fn($livewire) => $livewire->getFilteredTableQuery()))
            // // any native Filament Action or ActionGroup
            ->add(
                Action::make('export')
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
                    ->authorize(fn(): bool => auth()->user()?->can('View:ProjectsReport') ?? false)
                    ->disabled(function ($livewire): bool {
                        $hasSearchOrFilters = method_exists($livewire, 'hasActiveSearchOrFilters') && $livewire->hasActiveSearchOrFilters();
                        $hasActiveTab = property_exists($livewire, 'activeTab') && $livewire->activeTab !== 'all';

                        // Disable if neither search/filters nor a specific tab is active
                        return !$hasSearchOrFilters && !$hasActiveTab;
                    })
                    ->tooltip(function ($livewire): string {
                        $hasSearchOrFilters = method_exists($livewire, 'hasActiveSearchOrFilters') && $livewire->hasActiveSearchOrFilters();
                        $hasActiveTab = property_exists($livewire, 'activeTab') && $livewire->activeTab !== 'all';

                        if (!$hasSearchOrFilters && !$hasActiveTab) {
                            return 'Search, apply a filter, or select a tab first';
                        }

                        return 'Download matching projects as an Excel report';
                    })
                    ->before(function ($livewire, Action $action) {
                        // Check if filtered dataset has 0 matching records
                        if (!$livewire->getFilteredTableQuery()?->exists()) {
                            Notification::make()
                                ->title('No Data to Export')
                                ->body('There are no projects matching your filter criteria to export.')
                                ->danger()
                                ->send();

                            // Stop the action and prevent generating/downloading the file
                            $action->halt();
                        }
                    })
                    ->action(fn($livewire) => app(ProgramReportWorkbook::class)->download(
                        $livewire->getFilteredTableQuery()->reorder()->orderByRaw('start_date IS NULL ASC, start_date ASC'),
                        'projects-data-' . now()->format('Y-m-d-H-i'),
                    )),
            )
            ->add(
                Action::make('resetSearchAndFilters')
                    ->label('Reset Search & Filters')
                    ->icon('heroicon-o-arrow-path')
                    ->visible(fn(ListProjects $livewire): bool => $livewire->canResetSearchAndFilters())
                    ->action(fn(ListProjects $livewire) => $livewire->resetSearchAndFilters()),
            );
    }

    public static function newProgramActionBar(bool $openInNewTab = false): ResourceActionBar
    {
        return ResourceActionBar::make()->createMenu(static::class, $openInNewTab ? [
            ResourceActionBar::describe(
                static::importAction(),
                'Review new projects and updates from one workbook',
            ),
        ] : [], openInNewTab: $openInNewTab);
    }

    public static function exportForEditingAction(\Closure $query): Action
    {
        return Action::make('exportForEditing')
            ->label('Export for editing')
            ->icon('heroicon-o-pencil-square')
            ->tooltip('Includes matching projects with a serial number')
            ->visible(fn(): bool => static::canBulkEdit())
            ->authorize(fn(): bool => static::canBulkEdit())
            ->action(function ($livewire) use ($query) {
                $programs = $query($livewire)?->whereNotNull('crs_projects.serial_no')->notDraft();
                if (! $programs || ! (clone $programs)->reorder()->exists()) {
                    Notification::make()->warning()->title('No matching projects have a serial number')->send();

                    return null;
                }

                return response()->streamDownload(
                    fn() => app(ProgramBulkEdit::class)->write($programs, 'php://output'),
                    'projects-for-editing.xlsx',
                    ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
                );
            });
    }

    private static function canBulkEdit(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }

    private static function importAction(): Action
    {
        $reviews = app(ProgramImportReviewStore::class);
        $notifyNoChanges = static function (): void {
            Notification::make()->info()->title('No changes to import')
                ->body('No errors were found in the workbook. There are no new projects or updates to apply.')
                ->send();
        };

        return Action::make('importProjects')
            ->label('Import Excel')
            ->icon('heroicon-o-arrow-up-tray')
            ->extraAttributes([
                'x-tooltip' => "{ content: 'Upload a workbook to review new projects and updates', theme: \$store.theme, trigger: 'mouseenter', touch: false }",
                'x-on:click.capture' => '$el._tippy?.hide()',
            ])
            ->modalHeading('Import projects')
            ->modalDescription('Add new projects and update existing ones in a single Excel workbook.')
            ->modalIcon('heroicon-o-document-arrow-up')
            ->modalIconColor('primary')
            ->modalWidth('5xl')
            ->stickyModalHeader()
            ->extraModalWindowAttributes(['class' => 'program-import-window'])
            ->modalContent(fn () => view('crs.filament.components.program-import-modal-transition'))
            ->modalSubmitActionLabel('Apply changes')
            ->modalSubmitAction(fn(Action $action): Action => $action
                ->icon('heroicon-m-check')
                ->extraAttributes(['class' => 'program-import-apply']))
            ->visible(fn(): bool => static::canBulkEdit())
            ->authorize(fn(): bool => static::canBulkEdit())
            ->steps([
                Step::make('Upload workbook')
                    ->schema([
                        FileUpload::make('attachment')
                            ->label('Projects workbook')
                            ->helperText('Upload the import template or an editing export. You can add and update projects in the same file.')
                            ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                            ->maxSize(10240)
                            ->storeFiles(false)
                            ->required(),
                        Hidden::make('review_token'),
                    ])
                    ->afterValidation(function (Get $get, Set $set) use ($reviews, $notifyNoChanges): void {
                        if ($token = $get('review_token')) {
                            $reviews->forget($reviews->key($token));
                        }
                        $set('review_token', null);
                        $file = $get('attachment');
                        $file = is_array($file) ? reset($file) : $file;
                        try {
                            if (!$file instanceof TemporaryUploadedFile) {
                                throw new \RuntimeException('Upload the workbook again.');
                            }
                            // The ZIP reader needs a local path and can fail on long Livewire upload paths on Windows.
                            $workbook = tmpfile();
                            if ($workbook === false) {
                                throw new \RuntimeException('The workbook could not be opened. Try uploading it again.');
                            }
                            try {
                                $upload = $file->readStream();
                                if (!is_resource($upload) || !stream_copy_to_stream($upload, $workbook) || !fflush($workbook)) {
                                    throw new \RuntimeException('The workbook could not be read. Try uploading it again.');
                                }
                                $preview = app(ProgramBulkEdit::class)->preview(stream_get_meta_data($workbook)['uri']);
                            } finally {
                                if (is_resource($upload ?? null)) {
                                    fclose($upload);
                                }
                                fclose($workbook);
                            }
                        } catch (\Illuminate\Database\QueryException $error) {
                            report($error);
                            $preview = ['changes' => [], 'errors' => ['The workbook could not be checked. Try uploading it again.']];
                        } catch (\PhpOffice\PhpSpreadsheet\Reader\Exception | \RuntimeException $error) {
                            $preview = ['changes' => [], 'errors' => [$error->getMessage()]];
                        }
                        if (!$preview['changes'] && !$preview['errors']) {
                            $notifyNoChanges();

                            throw new Halt();
                        }
                        $token = (string) Str::uuid();
                        $reviews->put($reviews->key($token), $preview);
                        $set('review_token', $token);
                    }),
                Step::make('Review changes')
                    ->extraAttributes(['class' => 'program-import-review-step'])
                    ->schema([
                        Livewire::make(ProgramImportReview::class, fn(Get $get): array => ['token' => $get('review_token')])
                            ->columnSpanFull()
                            ->visible(fn(Get $get): bool => filled($get('review_token')))
                            ->key(fn(Get $get): string => 'program-import-review-' . $get('review_token')),
                    ]),
            ])
            ->action(function (array $data, Action $action) use ($reviews, $notifyNoChanges): void {
                $token = $data['review_token'] ?? null;
                if (!is_string($token)) {
                    Notification::make()->warning()->title('Review a workbook with valid changes before applying')->send();
                    $action->halt();
                }
                try {
                    $key = $reviews->key($token);
                    $result = Cache::lock($key . ':apply', 600)->get(function () use ($reviews, $key): array {
                        $counts = $reviews->counts($key);
                        if (!$counts || $counts['errors']) {
                            throw new \RuntimeException('Review a workbook with valid changes before applying.');
                        }
                        if ($counts['new'] || $counts['updates']) {
                            app(ProgramBulkEdit::class)->apply($reviews->changes($key, $counts));
                        }
                        $reviews->forget($key);

                        return ['created' => $counts['new'], 'updated' => $counts['updates']];
                    });
                    if ($result === false) {
                        throw new \RuntimeException('This workbook is already being applied.');
                    }
                } catch (\Illuminate\Database\QueryException $error) {
                    report($error);
                    Notification::make()->danger()->title('Workbook changes could not be applied')->send();
                    $action->halt();
                } catch (\RuntimeException $error) {
                    Notification::make()->danger()->title('Workbook changes were not applied')->body($error->getMessage())->send();
                    $action->halt();
                }
                if (!$result['created'] && !$result['updated']) {
                    $notifyNoChanges();

                    return;
                }
                Notification::make()->success()->title('Import completed successfully.')
                    ->body($result['created'] . ' created · ' . $result['updated'] . ' updated')->send();
            });
    }

    private static function downloadTemplateAction(): Action
    {
        $canDownload = fn(): bool => static::canBulkEdit()
            && (auth()->user()?->can('Download:ProgramImportTemplate') ?? false);

        return Action::make('downloadTemplate')
            ->label('Download Import Template')
            ->icon('heroicon-o-arrow-down-tray')
            ->tooltip('Download a blank Excel template for adding new projects')
            ->visible($canDownload)
            ->authorize($canDownload)
            ->action(function (Component $livewire, ProgramBulkEdit $workbook): StreamedResponse {
                $livewire->skipRender();

                return response()->streamDownload(
                    fn () => $workbook->writeTemplate('php://output'),
                    'Projects_Import_Template.xlsx',
                    ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
                );
            });
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('super_admin');
    }
}

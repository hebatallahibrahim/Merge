<?php

namespace App\Crs\Filament\Resources\ProjectResource\Pages;

use App\Crs\Filament\Resources\ProjectResource;
use App\Crs\Filament\Resources\ProjectResource\Tables\ProjectTable;
use App\Crs\Filament\Support\ActionBars\ResourceActionBar;
use App\Crs\Filament\Support\ActionBars\StickyBulkActionGroup;
use App\Crs\Filament\Support\Pages\Concerns\HasPageChrome;
use App\Crs\Filament\Traits\HasCustomBreadcrumbs;
use App\Crs\Models\Project;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

class DeletedProjects extends ManageRecords
{
    use HasCustomBreadcrumbs;
    use HasPageChrome;
    protected static string $resource = ProjectResource::class;
    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-trash';

    protected static ?string $navigationLabel = 'Deleted Projects';
    public function getHeading(): string
    {
        return 'Deleted Projects';
    }

    public function getSubheading(): ?string
    {
        return 'Restore deleted projects or permanently delete selected records.';
    }

    protected static ?string $breadcrumb = 'Deleted Projects';

    public ?string $fromDate = null;
    public ?string $toDate = null;

    protected function getTableQuery(): Builder
    {
        return parent::getTableQuery()->onlyTrashed();
    }

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->can('DeleteAny:Project') ?? false;
    }

    protected function actionBar(): ?ResourceActionBar
    {
        return ResourceActionBar::make()
            ->create(ProjectResource::class)
            ->add(
                Action::make('backToPrograms')
                    ->label('Back to Projects')
                    ->icon('heroicon-o-arrow-left')
                    ->url(fn(): string => ProjectResource::getUrl('index'))
                    ->visible(fn(): bool => ProjectResource::canViewAny()),
            );
    }

    protected function hasActionBarBulkActions(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return Table::make($this)
            ->query($this->getTableQuery())
            ->extraAttributes(['class' => 'deleted-projects-table'], merge: true)
            ->heading('Deleted Projects')
            ->description('Deleted projects are eligible for permanent removal after ' . Project::DELETED_RETENTION_MONTHS . ' months.')
            ->columns([
                ProjectTable::projectCodeColumn()
                    ->fontFamily(null)
                    ->size(null),

                TextColumn::make('sub_code')
                    ->label('Sub Code')
                    ->searchable(),

                TextColumn::make('title')
                    ->label('Title')
                    ->limit(30)
                    ->searchable(),

                TextColumn::make('deleted_at')
                    ->label('Deleted Date')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),

                TextColumn::make('days_until_pruned')
                    ->label('Days Left')
                    ->state(function (Project $record): string {
                        if (!$record->deleted_at) {
                            return '—';
                        }

                        $pruneDate = $record->deleted_at->copy()->addMonths(Project::DELETED_RETENTION_MONTHS);
                        $daysLeft = max(0, (int) ceil(now()->diffInDays($pruneDate, absolute: false)));

                        return "{$daysLeft} days";
                    })
                    ->badge()
                    ->color(fn(string $state): string => (int) $state <= 10 ? 'danger' : 'warning'),
            ])
            ->defaultSort('deleted_at', 'desc')
            ->actions([
                RestoreAction::make(),
                ForceDeleteAction::make(),
            ])
            ->emptyStateHeading('No deleted projects found')
            ->emptyStateDescription('Soft-deleted projects appear here until they are restored or permanently removed.')
            ->emptyStateIcon('heroicon-o-trash')
            ->toolbarActions([
                StickyBulkActionGroup::make([
                    RestoreBulkAction::make()->label('Restore selected'),
                    ForceDeleteBulkAction::make()->label('Permanently delete selected'),
                ]),
            ]);
    }

    public function getFooter(): View|null
    {
        return view('components.crs.global-sticky-tables');
    }
}

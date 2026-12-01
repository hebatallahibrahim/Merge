<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects;

use App\Domain\Project\Models\Project;
use App\Filament\Resources\Projects\Pages\CreateProject;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\RelationManagers\ArchiveLogRelationManager;
use App\Filament\Resources\Projects\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\Projects\RelationManagers\EngineeringStagesRelationManager;
use App\Filament\Resources\Projects\RelationManagers\FieldFormsRelationManager;
use App\Filament\Resources\Projects\RelationManagers\FollowUpsRelationManager;
use App\Filament\Resources\Projects\RelationManagers\IssuesRelationManager;
use App\Filament\Resources\Projects\RelationManagers\LifecycleRelationManager;
use App\Filament\Resources\Projects\RelationManagers\PaymentsRelationManager;
use App\Filament\Resources\Projects\RelationManagers\ReportsRelationManager;
use App\Filament\Resources\Projects\RelationManagers\StageHistoryRelationManager;
use App\Filament\Resources\Projects\RelationManagers\TechnicalChangesRelationManager;
use App\Filament\Resources\Projects\Schemas\ProjectForm;
use App\Filament\Resources\Projects\Tables\ProjectsTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static ?string $recordTitleAttribute = 'project_id';

    protected static ?int $navigationSort = 1;

    /**
     * A partner login sees only the wells its partner is building, in the
     * list, the search and by address. The policy checks each record too.
     */
    public static function getEloquentQuery(): Builder
    {
        // Work status and targets for every row in the same query (see withWorkFacts).
        $query = parent::getEloquentQuery()->withWorkFacts()->with('projectOwner');
        $user = auth()->user();

        return $user?->isPartner()
            ? $query->where('implementer_id', $user->implementer_id ?? 0)
            : $query;
    }

    public static function form(Schema $schema): Schema
    {
        return ProjectForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProjectsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            // Where the well stands in the Unified Program Lifecycle (1 December 2026).
            LifecycleRelationManager::class,
            EngineeringStagesRelationManager::class,
            FieldFormsRelationManager::class,
            DocumentsRelationManager::class,
            TechnicalChangesRelationManager::class,
            PaymentsRelationManager::class,
            IssuesRelationManager::class,
            ReportsRelationManager::class,
            StageHistoryRelationManager::class,
            // Not in the client's list of 28 November; kept, after it.
            FollowUpsRelationManager::class,
            ArchiveLogRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProjects::route('/'),
            'create' => CreateProject::route('/create'),
            'view' => ViewProject::route('/{record}'),
            'edit' => EditProject::route('/{record}/edit'),
        ];
    }

    /** Projects still needing a country are the ones needing attention. */
    public static function getNavigationBadge(): ?string
    {
        if (auth()->user()?->isPartner()) {
            return null;
        }

        $count = Project::whereNull('country_id')->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }
}

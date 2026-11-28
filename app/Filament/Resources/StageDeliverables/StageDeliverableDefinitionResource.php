<?php

declare(strict_types=1);

namespace App\Filament\Resources\StageDeliverables;

use App\Domain\Engineering\Models\StageDeliverableDefinition;
use App\Filament\Resources\StageDeliverables\Pages\CreateStageDeliverableDefinition;
use App\Filament\Resources\StageDeliverables\Pages\EditStageDeliverableDefinition;
use App\Filament\Resources\StageDeliverables\Pages\ListStageDeliverableDefinitions;
use App\Filament\Resources\StageDeliverables\Schemas\StageDeliverableDefinitionForm;
use App\Filament\Resources\StageDeliverables\Tables\StageDeliverableDefinitionsTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * What the partner must submit at each engineering stage.
 *
 * Held as data so the list can be set without a deployment. Empty until
 * Engineering supplies it.
 */
class StageDeliverableDefinitionResource extends Resource
{
    protected static ?string $model = StageDeliverableDefinition::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?string $navigationLabel = 'Stage deliverables';

    protected static string|\UnitEnum|null $navigationGroup = 'System Settings';

    protected static ?int $navigationSort = 11;

    // Shown under each stage on the project's Engineering tab instead;
    // the client does not want it in the side menu.
    protected static bool $shouldRegisterNavigation = false;

    /** The general list only. Template items are edited with their template. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereNull('engineering_template_stage_id');
    }

    public static function form(Schema $schema): Schema
    {
        return StageDeliverableDefinitionForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return StageDeliverableDefinitionsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStageDeliverableDefinitions::route('/'),
            'create' => CreateStageDeliverableDefinition::route('/create'),
            'edit' => EditStageDeliverableDefinition::route('/{record}/edit'),
        ];
    }
}

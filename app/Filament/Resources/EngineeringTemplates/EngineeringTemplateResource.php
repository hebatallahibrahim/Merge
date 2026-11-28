<?php

declare(strict_types=1);

namespace App\Filament\Resources\EngineeringTemplates;

use App\Domain\Engineering\Models\EngineeringTemplate;
use App\Filament\Resources\EngineeringTemplates\Pages\CreateEngineeringTemplate;
use App\Filament\Resources\EngineeringTemplates\Pages\EditEngineeringTemplate;
use App\Filament\Resources\EngineeringTemplates\Pages\ListEngineeringTemplates;
use App\Filament\Resources\EngineeringTemplates\Schemas\EngineeringTemplateForm;
use App\Filament\Resources\EngineeringTemplates\Tables\EngineeringTemplatesTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * Which engineering stages each kind of well goes through, and what each
 * stage asks for: the client's "large well, all sixteen; small well,
 * four", kept as data the team can change.
 */
class EngineeringTemplateResource extends Resource
{
    protected static ?string $model = EngineeringTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $navigationLabel = 'Stage templates';

    protected static ?string $modelLabel = 'stage template';

    protected static ?string $slug = 'stage-templates';

    protected static string|\UnitEnum|null $navigationGroup = 'System Settings';

    protected static ?int $navigationSort = 10;

    // The client wants templates picked on the project's Engineering tab,
    // not kept as a page in the side menu.
    protected static bool $shouldRegisterNavigation = false;

    public static function form(Schema $schema): Schema
    {
        return EngineeringTemplateForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return EngineeringTemplatesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEngineeringTemplates::route('/'),
            'create' => CreateEngineeringTemplate::route('/create'),
            'edit' => EditEngineeringTemplate::route('/{record}/edit'),
        ];
    }
}

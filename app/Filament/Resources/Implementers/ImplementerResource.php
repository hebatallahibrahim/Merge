<?php

declare(strict_types=1);

namespace App\Filament\Resources\Implementers;

use App\Domain\Implementer\Models\Implementer;
use App\Filament\Resources\Implementers\Pages\CreateImplementer;
use App\Filament\Resources\Implementers\Pages\EditImplementer;
use App\Filament\Resources\Implementers\Pages\ListImplementers;
use App\Filament\Resources\Implementers\Pages\ViewImplementer;
use App\Filament\Resources\Implementers\RelationManagers\AgreementsRelationManager;
use App\Filament\Resources\Implementers\RelationManagers\LoginsRelationManager;
use App\Filament\Resources\Implementers\RelationManagers\PricesRelationManager;
use App\Filament\Resources\Implementers\RelationManagers\ProjectsRelationManager;
use App\Filament\Resources\Implementers\Schemas\ImplementerForm;
use App\Filament\Resources\Implementers\Tables\ImplementersTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class ImplementerResource extends Resource
{
    protected static ?string $model = Implementer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationLabel = 'Partners';

    // The client calls them partners. The model keeps its original name,
    // but every title, button and URL says partner.
    protected static ?string $modelLabel = 'partner';

    protected static ?string $pluralModelLabel = 'partners';

    protected static ?string $slug = 'partners';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return ImplementerForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ImplementersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            // Screen 03 of the Operations workflow: the partner's wells first.
            ProjectsRelationManager::class,
            AgreementsRelationManager::class,
            PricesRelationManager::class,
            LoginsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListImplementers::route('/'),
            'create' => CreateImplementer::route('/create'),
            'view' => ViewImplementer::route('/{record}'),
            'edit' => EditImplementer::route('/{record}/edit'),
        ];
    }
}

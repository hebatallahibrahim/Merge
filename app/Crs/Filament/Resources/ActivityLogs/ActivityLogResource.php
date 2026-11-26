<?php

namespace App\Crs\Filament\Resources\ActivityLogs;

use App\Crs\Filament\Resources\ActivityLogs\Pages\CreateActivityLog;
use App\Crs\Filament\Resources\ActivityLogs\Pages\EditActivityLog;
use App\Crs\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Crs\Filament\Resources\ActivityLogs\Schemas\ActivityLogForm;
use App\Crs\Filament\Resources\ActivityLogs\Tables\ActivityLogsTable;
use App\Crs\Filament\Resources\BaseResource;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Spatie\Activitylog\Models\Activity;

class ActivityLogResource extends BaseResource
{
    protected static ?string $navigationLabel = 'Logs';

    protected static ?int $navigationSort = 2;
    protected static ?string $model = Activity::class;
    protected static ?string $navigationParentItem = 'System';

    // protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;
    // protected static BackedEnum|string|null $activeNavigationIcon = 'heroicon-s-identification';
    protected static bool $shouldRegisterNavigation = true;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('ViewAny:Activity') ?? false;
    }
    public static function form(Schema $schema): Schema
    {
        return ActivityLogForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ActivityLogsTable::configure($table);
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
            'index' => ListActivityLogs::route('/'),
            // 'create' => CreateActivityLog::route('/create'),
            // 'edit' => EditActivityLog::route('/{record}/edit'),
        ];
    }

    // Audit entries are never edited or deleted from the UI (BUG-017).
    public static function canDelete(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function canEdit(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return false;
    }
}

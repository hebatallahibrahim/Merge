<?php

declare(strict_types=1);

namespace App\Filament\Resources\StageDurations;

use App\Domain\Project\Models\StageDuration;
use App\Filament\Resources\StageDurations\Pages\ManageStageDurations;
use App\Filament\Resources\StageDurations\Schemas\StageDurationForm;
use App\Filament\Resources\StageDurations\Tables\StageDurationsTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * How long each project stage should take, in general or for a country
 * and well type (the client's workbook of 19 November 2026: "configurable
 * timelines by country and well type"). Target dates and the daily
 * overdue alerts are worked out from these.
 *
 * The client has not given durations yet, so the list starts empty and
 * no target is set until Operations fill it in.
 */
class StageDurationResource extends Resource
{
    protected static ?string $model = StageDuration::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?string $navigationLabel = 'Stage Durations';

    protected static string|\UnitEnum|null $navigationGroup = 'System Settings';

    // Reached from System Settings at the foot of the side menu and from
    // the top menu (client's menu order, 28 November 2026).
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 12;

    /** The charity's own planning: not shown to partner logins. */
    public static function canViewAny(): bool
    {
        return ! (auth()->user()?->isPartner() ?? true);
    }

    /** Setting timelines is running projects; everyone else reads them. */
    public static function canCreate(): bool
    {
        return auth()->user()?->role?->managesProjects() ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return self::canCreate();
    }

    public static function canDelete(Model $record): bool
    {
        return self::canCreate();
    }

    public static function form(Schema $schema): Schema
    {
        return StageDurationForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return StageDurationsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageStageDurations::route('/'),
        ];
    }
}

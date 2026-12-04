<?php

declare(strict_types=1);

namespace App\Filament\Resources\Staff;

use App\Enums\UserRole;
use App\Filament\Resources\Staff\Pages\ManageStaff;
use App\Filament\Resources\Staff\Schemas\StaffForm;
use App\Filament\Resources\Staff\Tables\StaffTable;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The charity's staff accounts and their roles, so a developer no longer
 * has to make them (the features checklist: "needed before the team is
 * rolled out"). Partner logins are made on the partner's own Logins tab.
 *
 * Administrators only: a role decides what someone may sign and change.
 */
class StaffResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $navigationLabel = 'Staff';

    protected static ?string $modelLabel = 'staff member';

    protected static ?string $slug = 'staff';

    protected static string|\UnitEnum|null $navigationGroup = 'System Settings';

    // Reached from System Settings at the foot of the side menu and from
    // the top menu (client's menu order, 28 November 2026).
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 20;

    private static function isAdministrator(): bool
    {
        return auth()->user()?->role === UserRole::Administrator;
    }

    public static function canViewAny(): bool
    {
        return self::isAdministrator();
    }

    public static function canCreate(): bool
    {
        return self::isAdministrator();
    }

    public static function canEdit(Model $record): bool
    {
        return self::isAdministrator();
    }

    /** Never yourself: an Administrator cannot lock themselves out. */
    public static function canDelete(Model $record): bool
    {
        return self::isAdministrator() && ! $record->is(auth()->user());
    }

    /** Staff only; partner logins belong to their partner. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where(fn (Builder $q) => $q->whereNull('role')->orWhere('role', '!=', UserRole::Partner->value));
    }

    public static function form(Schema $schema): Schema
    {
        return StaffForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return StaffTable::configure($table);
    }

    public static function getPages(): array
    {
        return ['index' => ManageStaff::route('/')];
    }
}

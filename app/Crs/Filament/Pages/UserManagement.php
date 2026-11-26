<?php

namespace App\Crs\Filament\Pages;

use App\Crs\Filament\Widgets\UserManagementWidgets;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

class UserManagement extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    // protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-document-text';

    protected string $view = 'crs.filament.pages.user-management';

    protected static UnitEnum|string|null $navigationGroup = 'Administration';

    protected static ?string $title = 'User Management';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('View:UserManagement') ?? false;
    }

    protected function getHeaderWidgets(): array
    {
        return [
            UserManagementWidgets::class,
        ];
    }
}

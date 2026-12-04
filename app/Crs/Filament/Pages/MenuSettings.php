<?php

namespace App\Crs\Filament\Pages;

use App\Crs\Filament\Traits\HasCustomBreadcrumbs;
use App\Crs\Filament\Widgets\SystemSettingsWidgets;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

// use App\Crs\Filament\Widgets\SystemSettingsWidgets;

class MenuSettings extends Page
{
    use HasCustomBreadcrumbs;

    public function getBreadcrumb(): ?string
    {
        return 'Project Settings';
    }
    protected static ?string $navigationLabel = 'Project Settings';

    protected static UnitEnum|string|null $navigationGroup = 'MENU SETTINGS';
    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-cog-6-tooth';
    protected static ?int $navigationSort = 1;
    protected static bool $shouldRegisterNavigation = true;

    public ?string $heading = 'Project Settings';

    protected string $view = 'crs.filament.pages.menu-settings';


    public static function canAccess(): bool
    {
        return auth()->user()?->can('View:MenuSettings') ?? false;
    }

    protected function getHeaderWidgets(): array
    {
        return [
            SystemSettingsWidgets::class,
        ];
    }
}

<?php

namespace App\Crs\Filament\Pages;

use App\Crs\Filament\Traits\HasCustomBreadcrumbs;
use App\Crs\Filament\Widgets\SystemOverviewWidget;
use App\Crs\Filament\Widgets\SystemSettingsWidgets;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

// use App\Crs\Filament\Widgets\SystemSettingsWidgets;

class System extends Page
{
    use HasCustomBreadcrumbs;

    public function getBreadcrumb(): ?string
    {
        return 'System';
    }
    protected static ?string $navigationLabel = 'System';

    protected static UnitEnum|string|null $navigationGroup = 'MENU SETTINGS';
    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-cpu-chip';
    protected static ?int $navigationSort = 1;
    protected static bool $shouldRegisterNavigation = true;

    // protected string $view = 'crs.filament.pages.menu-settings';



    // أمان الصفحة: السوبر أدمن والأدمن فقط
    public static function canAccess(): bool
    {
        return auth()->user()?->can('View:System') ?? false;
    }

    protected function getHeaderWidgets(): array
    {
        return [
            \App\Crs\Livewire\SystemOverviewWidget::class,
        ];
    }
}

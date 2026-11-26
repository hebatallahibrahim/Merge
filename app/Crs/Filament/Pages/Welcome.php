<?php

namespace App\Crs\Filament\Pages;

use App\Crs\Filament\Resources\ProjectResource\Widgets\ProjectOverview;
use App\Crs\Filament\Traits\HasCustomBreadcrumbs;
use App\Crs\Filament\Widgets\DashboardNavigationLinks;
use App\Crs\Filament\Widgets\GuidanceWidget;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

class Welcome extends Page
{
    use HasCustomBreadcrumbs;
    protected static string|UnitEnum|null $navigationGroup = 'MAIN';

    // Use the hand-raised icon instead of home
    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-hand-raised';
    // protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-home';


    // protected static BackedEnum|string|null $navigationIcon = 'phosphor-hand-waving';

    protected static ?int $navigationSort = -2;
    protected string $view = 'crs.filament.pages.welcome';

    protected static ?string $navigationLabel = 'Welcome';


    public static function canAccess(): bool
    {
        return auth()->user()?->can('View:Dashboard') ?? false;
    }


    public function getTitle(): string|Htmlable
    {
        return 'Welcome';
    }
    public function getHeading(): string|Htmlable
    {
        return 'Welcome ' . (ucfirst(auth()->user()?->name ?? 'User')) . ' 👋🏻';
    }

    public function getSubheading(): Htmlable|string|null
    {
        return 'Quick overview of the system';
    }

    public function getBreadcrumb(): string|Htmlable
    {
        return 'Welcome';
    }



    protected function getHeaderWidgets(): array
    {
        return [
            ProjectOverview::class,
            // GuidanceWidget::class,
        ];
    }


    // this is the part of guidance steps 
    public function getSteps(): array
    {
        return config('guidance.steps');
    }




}

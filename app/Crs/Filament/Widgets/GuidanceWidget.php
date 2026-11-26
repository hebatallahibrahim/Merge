<?php

namespace App\Crs\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\Widget;

class GuidanceWidget extends Widget
{
    protected string $view = 'crs.filament.widgets.guidance-widget';

    protected int|string|array $columnSpan = 'full';

    // Optional: set widget sort order on dashboard
    protected static ?int $sort = 2;

    // public static function canView(): bool
    // {
    //     return auth()->user()?->can('View:GuidanceWidget') ?? false;

    // }


    public function getStats(): array
    {
        return [
            // Add your stats here
        ];
    }
    public function getSteps(): array
    {
        return config('guidance.steps', []);
    }
}

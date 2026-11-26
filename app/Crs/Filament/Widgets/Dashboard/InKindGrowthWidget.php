<?php

namespace App\Crs\Filament\Widgets\Dashboard;

class InKindGrowthWidget extends GrowthChartWidget
{
    public static function canView(): bool
    {
        $user = auth()->user();

        return ($user?->can('ViewAny:Project') ?? false);
    }

    protected function metric(): string
    {
        return 'inkind';
    }

    protected function title(): string
    {
        return 'The Growth of In-kind Donations';
    }

    protected function color(): string
    {
        return '#7B2A6E';
    }

    protected function prefix(): string
    {
        return '$';
    }

    protected function withProjection(): bool
    {
        return true;
    }

    protected function icon(): string
    {
        return 'heroicon-o-gift';
    }
}
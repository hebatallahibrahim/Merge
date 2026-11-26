<?php

namespace App\Crs\Filament\Widgets\Dashboard;

class TotalAidGrowthWidget extends GrowthChartWidget
{
    public static function canView(): bool
    {
        $user = auth()->user();

        return ($user?->can('ViewAny:Project') ?? false);
    }

    protected function metric(): string
    {
        return 'total';
    }

    protected function title(): string
    {
        return 'Growth of Total Aid';
    }

    protected function subtitle(): ?string
    {
        return 'Cash + in-kind per year';
    }

    protected function color(): string
    {
        return '#2FB344';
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
        return 'heroicon-o-banknotes';
    }
}
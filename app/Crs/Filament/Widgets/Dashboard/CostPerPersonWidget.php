<?php

namespace App\Crs\Filament\Widgets\Dashboard;

class CostPerPersonWidget extends GrowthChartWidget
{
    public static function canView(): bool
    {
        $user = auth()->user();

        return ($user?->can('ViewAny:Project') ?? false);
    }

    protected function metric(): string
    {
        return 'cost';
    }

    protected function title(): string
    {
        return 'Cost-effectiveness ratio';
    }

    protected function subtitle(): ?string
    {
        return 'Cost of aid per person';
    }

    protected function color(): string
    {
        return '#6B7280';
    }

    // a falling cost is the good direction
    protected function lowerIsBetter(): bool
    {
        return true;
    }

    protected function format(float $value): string
    {
        return '$' . number_format($value, 2);
    }

    protected function icon(): string
    {
        return 'heroicon-o-scale';
    }
}
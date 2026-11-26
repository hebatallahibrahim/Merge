<?php

namespace App\Crs\Filament\Widgets\Dashboard;

class CashFundsGrowthWidget extends GrowthChartWidget
{
    public static function canView(): bool
    {
        $user = auth()->user();

        return ($user?->can('ViewAny:Project') ?? false)
            && ($user?->hasAnyRole(['super_admin', 'admin', 'reporter', 'compliance', 'auditor']) ?? false);
    }

    protected function metric(): string
    {
        return 'cash';
    }

    protected function title(): string
    {
        return 'The Growth of Cash Funds';
    }

    protected function color(): string
    {
        return '#1E9BD7';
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
        return 'heroicon-o-currency-dollar';
    }
}
<?php

namespace App\Crs\Filament\Widgets\Dashboard;

class BeneficiariesGrowthWidget extends GrowthChartWidget
{
    public static function canView(): bool
    {
        return auth()->user()?->can('ViewAny:Project') ?? false;
    }

    protected function metric(): string
    {
        return 'beneficiaries';
    }

    protected function title(): string
    {
        return 'Social Impact — The Growth of Beneficiaries (Individuals)';
    }

    protected function color(): string
    {
        return '#FFB81C';
    }

    protected function icon(): string
    {
        return 'heroicon-o-users';
    }
}
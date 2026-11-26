<?php

namespace App\Crs\Support;

use Filament\Widgets\Concerns\InteractsWithPageFilters;

trait ReadsDashboardFilters
{
    use InteractsWithPageFilters;

    protected function dashboardFilters(): DashboardFilters
    {
        return DashboardFilters::fromArray($this->pageFilters ?? []);
    }
}
<?php

namespace App\Crs\Filament\Widgets;

use App\Crs\Models\Project;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\DB;

class ProjectsCountryMap extends Widget
{
    protected string $view = 'crs.filament.widgets.projects-country-map';

    public array $activeCountries = [];

    public array $countryCounts = [];

    public function mount()
    {
        $this->activeCountries = Project::pluck('country')->unique()->toArray();
        $this->countryCounts = Project::groupBy('country')
            ->select('country', DB::raw('count(*) as count'))
            ->pluck('count', 'country')
            ->toArray();
    }
}

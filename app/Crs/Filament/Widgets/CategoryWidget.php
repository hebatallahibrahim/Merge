<?php

namespace App\Crs\Filament\Widgets;

use App\Crs\Models\Category;
use App\Crs\Models\Project;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class CategoryWidget extends BaseWidget
{
    protected function getStats(): array
    {
        //     $categories = Category::withCount('projects')->get();
        // $content = `stat::make({$categories[1]->projects_count},{$categories[1]->projects_count}),`;
        return [

            // foreach ($variable as $key => $value) {
            //     # code...
            // }
            // stat::make($categories->pluck('name'),$categories[1]->projects_count),
            // stat::make("Projects",Project=>count())
            // $content
        ];
    }
}

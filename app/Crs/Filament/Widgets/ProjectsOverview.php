<?php

namespace App\Crs\Filament\Widgets;

use App\Crs\Models\Category;
use App\Crs\Models\Project;
use Filament\Support\Enums\IconPosition;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ProjectsOverview extends BaseWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {

        $projects = Project::count();
        $submitted = Project::where('status', 'Submitted')->count();
        $pending = Project::where('status', 'Pending')->count();
        $countries = Project::distinct('country')->count('country');
        $categories = Category::count();
        $categoriesInProject = Project::distinct('category_id')->count('category_id');

        return [
            Stat::make('Total Projects', $projects)
                ->description('All registered projects in the system')
                ->descriptionIcon('heroicon-o-clipboard-document-list', IconPosition::Before)
                ->color('')
                ->chart([$projects - 5, $projects]),

            Stat::make('Submitted Projects', $submitted)
                ->description('Projects that have been successfully submitted')
                ->descriptionIcon('heroicon-o-check-circle', IconPosition::Before)
                ->color('success')
                ->chart([$submitted - 3, $submitted]),

            Stat::make('Pending Projects', $pending)
                ->description('Projects awaiting review or approval')
                ->descriptionIcon('heroicon-o-clock', IconPosition::Before)
                ->color('warning')
                ->chart([$pending - 2, $pending]),

            Stat::make('Countries', $countries)
                ->description('Number of countries in projects')
                ->descriptionIcon('heroicon-s-globe-alt', IconPosition::Before)
                ->color('warning')
                ->chart([$countries - 2, $countries]),

            Stat::make('Categories', $categories)
                ->description('All registered projects in the system')
                ->descriptionIcon('heroicon-s-tag', IconPosition::Before)
                ->color('warning')
                ->chart([$categories - 2, $categories]),
        ];
    }
}

<?php

namespace App\Crs\Filament\Widgets;

use App\Crs\Models\Project;
use Filament\Support\Enums\IconPosition;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class AidImpact extends BaseWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected function getStats(): array
    {
        $total_shelter = Project::sum('shelter');
        $total_liters = Project::sum('liters');
        $total_wells = Project::sum('wells');
        $total_families = Project::sum('families_households');
        $total_individuals = Project::sum('individuals');
        $total_beneficiaries = Project::sum('total_beneficiaries');
        $total_meals = Project::sum('meals');
        $total_masjid = Project::sum('masjid');
        $total_orphans = Project::sum('orphans');

        $total_agreement = Project::sum('agreement_amount');
        $total_completion = Project::sum('completion_amount');
        $total_differentiation = $total_agreement - $total_completion;
        $progress = $total_agreement > 0
            ? round(($total_completion / $total_agreement) * 100, 1)
            : 0;
        $differentiation_progress = $total_agreement > 0
            ? round(($total_differentiation / $total_agreement) * 100, 1)
            : 0;

        return [
            Stat::make('Shelters', $total_shelter)
                ->description('Total number of shelters provided')
                ->descriptionIcon('heroicon-o-home', IconPosition::Before)
                ->color('primary')
                ->chart([$total_shelter - 5, $total_shelter]),

            Stat::make('Water Liters', $total_liters)
                ->description('Total liters of water distributed')
                ->descriptionIcon('heroicon-o-beaker', IconPosition::Before)
                ->color('info')
                ->chart([$total_liters - 100, $total_liters]),

            Stat::make('Wells', $total_wells)
                ->description('Constructed and active water wells')
                ->descriptionIcon('heroicon-o-globe-alt', IconPosition::Before)
                ->color('primary')
                ->chart([$total_wells - 2, $total_wells]),

            Stat::make('Families Supported', $total_families)
                ->description('Families that received assistance')
                ->descriptionIcon('heroicon-o-users', IconPosition::Before)
                ->color('success')
                ->chart([$total_families - 5, $total_families]),

            Stat::make('Individuals Supported', $total_individuals)
                ->description('Individuals directly benefited')
                ->descriptionIcon('heroicon-o-user', IconPosition::Before)
                ->color('success')
                ->chart([$total_individuals - 10, $total_individuals]),

            Stat::make('Total Beneficiaries', $total_beneficiaries)
                ->description('Overall number of beneficiaries reached')
                ->descriptionIcon('heroicon-o-user-group', IconPosition::Before)
                ->color('success')
                ->chart([$total_beneficiaries - 20, $total_beneficiaries]),

            Stat::make('Meals Distributed', $total_meals)
                ->description('Total meals delivered to beneficiaries')
                ->descriptionIcon('heroicon-o-cake', IconPosition::Before)
                ->color('warning')
                ->chart([$total_meals - 50, $total_meals]),

            Stat::make('Mosques Built', $total_masjid)
                ->description('Mosques constructed or supported')
                ->descriptionIcon('heroicon-o-building-library', IconPosition::Before)
                ->color('primary')
                ->chart([$total_masjid - 1, $total_masjid]),

            Stat::make('Orphans Supported', $total_orphans)
                ->description('Orphans receiving continuous support')
                ->descriptionIcon('heroicon-o-heart', IconPosition::Before)
                ->color('danger')
                ->chart([$total_orphans - 3, $total_orphans]),

            Stat::make('Agreement Amount', '$'.number_format($total_agreement))
                ->description('Total agreed funding amount')
                ->descriptionIcon('heroicon-o-document-text', IconPosition::Before)
                ->color('info')
                ->chart([
                    max($total_agreement * 0.7, 0),
                    $total_agreement,
                ]),

            Stat::make('Completed Amount', '$'.number_format($total_completion))
                ->description("Completion rate: {$progress}%")
                // ->description('Total completed funding amount')
                ->descriptionIcon('heroicon-o-check-circle', IconPosition::Before)
                ->color(
                    $progress >= 80 ? 'success' : ($progress >= 50 ? 'warning' : 'danger')
                )
                ->chart([
                    max($total_completion * 0.7, 0),
                    $total_completion,
                ]),

            Stat::make('Remaining Difference', '$'.number_format($total_differentiation))
                ->description('Uncompleted funding gap')
                ->description("Gap: {$differentiation_progress}%")

                ->descriptionIcon('heroicon-o-exclamation-triangle', IconPosition::Before)
                ->color($total_differentiation > 0 ? 'danger' : 'success')
                ->chart([
                    max($total_differentiation * 0.7, 0),
                    $total_differentiation,
                ]),
        ];
    }
}

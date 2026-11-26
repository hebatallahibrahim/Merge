<?php

namespace App\Crs\Filament\Widgets;

use App\Crs\Models\Project;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class DonationTypes extends BaseWidget
{
    protected static ?int $sort = 2;

    // protected int|string|array $columnSpan = 'full';
    protected int|string|array $columnSpan = 'full';

    protected function getStats(): array
    {
        $cash = Project::where('donate_type', 'Cash')->count();
        $in_kind = Project::where('donate_type', 'In_kind')->count();

        return [
            Stat::make('Cash', $cash)
                ->description('Cash funded projects')
                ->icon('heroicon-o-banknotes')
                ->color('success'),

            Stat::make('In-Kind', $in_kind)
                ->description('In-kind donations')
                ->icon('heroicon-o-gift')
                ->color('info'),
        ];
    }
}

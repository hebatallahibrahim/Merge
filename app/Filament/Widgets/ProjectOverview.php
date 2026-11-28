<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Domain\Project\Models\PaymentStatus;
use App\Domain\Project\Models\Project;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * The four numbers Operations actually needs at a glance. Two of them
 * are queues: things waiting on a decision rather than totals.
 */
class ProjectOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    /** Welcome page, top left: the four cards two by two (client, 28 Nov 2026). */
    protected int|string|array $columnSpan = ['default' => 'full', 'lg' => 5];

    protected int|array|null $columns = 2;

    /** Figures across every well, which are not a partner's to see. */
    public static function canView(): bool
    {
        return ! (auth()->user()?->isPartner() ?? false);
    }

    protected function getStats(): array
    {
        $awaitingCountry = Project::whereNull('country_id')->count();

        // Open wells only: a closed well keeps its funding status, and
        // counting the 693 closed ones made this read 696.
        $readyToExecute = Project::whereIn('payment_status', [
            PaymentStatus::ReadyForExecution->value,
            PaymentStatus::FullyFunded->value,
        ])->whereNotNull('country_id')
            ->whereNotIn('status', ['closed', 'cancelled'])
            ->count();

        $active = Project::whereNotIn('status', ['closed', 'cancelled'])->count();

        $closed = Project::where('status', 'closed')->count();

        return [
            Stat::make('Awaiting country', (string) $awaitingCountry)
                ->description('Gifts received, destination not yet decided')
                ->color($awaitingCountry > 0 ? 'warning' : 'success'),

            Stat::make('Funded 70% or more', (string) $readyToExecute)
                ->description('Open wells past the funding threshold')
                ->color('info'),

            Stat::make('Active projects', (string) $active)
                ->description('Not yet closed or cancelled'),

            Stat::make('Completed', (string) $closed)
                ->description('Closed after technical acceptance')
                ->color('success'),
        ];
    }
}

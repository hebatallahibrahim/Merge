<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Domain\Report\Support\WelcomeFigures;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

/**
 * The four numbers Operations actually needs at a glance. Two of them
 * are queues: things waiting on a decision rather than totals.
 *
 * Each card carries a small chart of what lies behind its number (the
 * client asked on 28 November 2026 for the cards to read as an
 * infographic): how long gifts have waited for a country, the share of
 * open wells past the funding threshold, where the active wells are, and
 * wells completed year by year. Drawn on the server as plain SVG, so the
 * page loads no chart library. The page's filters narrow every figure
 * (3 December 2026); the figures themselves are in WelcomeFigures.
 */
class ProjectOverview extends Widget
{
    use InteractsWithPageFilters;

    protected string $view = 'filament.widgets.project-overview';

    protected static ?int $sort = 1;

    // Upper left of Welcome, the four cards in two rows (client, 28 Nov 2026).
    protected int|string|array $columnSpan = 1;

    /** Figures across every well, which are not a partner's to see. */
    public static function canView(): bool
    {
        return ! (auth()->user()?->isPartner() ?? false);
    }

    public function getViewData(): array
    {
        $figures = new WelcomeFigures($this->pageFilters);

        return [
            'awaiting' => $figures->awaitingCountry(),
            'funded' => $figures->funded(),
            'active' => $figures->active(),
            'completed' => $figures->completed(),
        ];
    }
}

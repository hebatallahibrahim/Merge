<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Report\Support\DashboardFilters;
use App\Domain\Report\Support\ProjectKpis;
use App\Domain\Report\Support\WelcomeFigures;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * The Welcome page's figures laid out for printing or saving as PDF,
 * for the filters it was opened with (client, 3 December 2026: the CRS
 * dashboard has a PDF). The same figures as the page, from WelcomeFigures.
 */
class PrintWelcomeController extends Controller
{
    public function __invoke(Request $request): View
    {
        // Figures across every well: the charity's staff only.
        abort_if($request->user()?->isPartner() ?? true, 403);

        $filters = DashboardFilters::clean($request->query());
        $figures = new WelcomeFigures($filters);

        return view('welcome.print', [
            'scope' => DashboardFilters::describe($filters),
            'awaiting' => $figures->awaitingCountry(),
            'funded' => $figures->funded(),
            'active' => $figures->active(),
            'completed' => $figures->completed(),
            'countries' => $figures->byCountry(),
            'queues' => collect((new ProjectKpis($filters))->queues())->map->count()->all(),
        ]);
    }
}

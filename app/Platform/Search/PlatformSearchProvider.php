<?php

declare(strict_types=1);

namespace App\Platform\Search;

use App\Models\User;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\GlobalSearch\GlobalSearchResults;
use Filament\GlobalSearch\Providers\Contracts\GlobalSearchProvider;

/**
 * The search field at the top of both modules (Ctrl K / Cmd K), finding
 * wells, gifts, programmes and partners wherever the person is: a CRS user
 * can reach a well without switching module first, and the other way round.
 */
final class PlatformSearchProvider implements GlobalSearchProvider
{
    public function getResults(string $query): ?GlobalSearchResults
    {
        $user = auth()->user();
        $results = GlobalSearchResults::make();

        foreach (app(PlatformSearch::class)->search($query, $user instanceof User ? $user : null) as $group) {
            $results->category(
                $group['module']->badge().' · '.$group['label'],
                array_map(fn (array $hit): GlobalSearchResult => new GlobalSearchResult(
                    title: $hit['title'],
                    url: $hit['url'],
                    details: $hit['details'],
                ), $group['results']),
            );
        }

        return $results;
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Domain\Report\Support\WelcomeFigures;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

/**
 * Where the wells are: one bubble per country, sized by its wells, with
 * the countries listed beside it, as the CRS dashboard's footprint map
 * (client, 3 December 2026). By country, because almost no well carries
 * its own coordinates yet.
 */
class WellsMap extends Widget
{
    use InteractsWithPageFilters;

    protected string $view = 'filament.widgets.wells-map';

    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return ! (auth()->user()?->isPartner() ?? true);
    }

    public function getViewData(): array
    {
        $countries = (new WelcomeFigures($this->pageFilters))->byCountry();

        return [
            'countries' => $countries,
            'mapped' => array_values(array_filter($countries, fn (array $c): bool => $c['lat'] !== null)),
            'total' => array_sum(array_column($countries, 'wells')),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Project\States;

/** Destination decided, ready for an implementer. */
final class CountryAssigned extends ProjectState
{
    public static string $name = 'country_assigned';

    public function label(): string
    {
        return 'Country Assigned';
    }

    public function color(): string
    {
        return 'info';
    }

}

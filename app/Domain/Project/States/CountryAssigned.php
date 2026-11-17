<?php

declare(strict_types=1);

namespace App\Domain\Project\States;

/** Destination decided, ready for an implementer. */
final class CountryAssigned extends ProjectState
{
    public static string $name = 'country_assigned';

    /**
     * The team chooses a full location (country, province, village and
     * the coordinates), not just a country, so the stage says so.
     */
    public function label(): string
    {
        return 'Location Assigned';
    }

    /**
     * Virtuous already holds wells at this value, and its Well Status
     * field may be a fixed list, so the CRM keeps the original wording.
     */
    public function crmLabel(): string
    {
        return 'Country Assigned';
    }

    public function color(): string
    {
        return 'info';
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Project\States;

/**
 * A gift has arrived but no country has been decided. Form items cover
 * groups of countries, so this cannot come from the donation itself.
 */
final class DonationReceived extends ProjectState
{
    public static string $name = 'donation_received';

    public function label(): string
    {
        return 'Donation Received';
    }

    public function color(): string
    {
        return 'gray';
    }

    public function isReportableToVirtuous(): bool
    {
        return false;
    }
}

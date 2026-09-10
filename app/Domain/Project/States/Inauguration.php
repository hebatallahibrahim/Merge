<?php

declare(strict_types=1);

namespace App\Domain\Project\States;

/** Handover to the community. Requires the final compilation report. */
final class Inauguration extends ProjectState
{
    public static string $name = 'inauguration';

    public function label(): string
    {
        return 'Inauguration';
    }

    public function color(): string
    {
        return 'success';
    }

    public function requiresFunding(): bool
    {
        return true;
    }
}

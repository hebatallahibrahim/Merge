<?php

declare(strict_types=1);

namespace App\Domain\Project\States;

/** Pump and tank installation. Requires the construction report. */
final class Construction extends ProjectState
{
    public static string $name = 'construction';

    public function label(): string
    {
        return 'Construction';
    }

    public function color(): string
    {
        return 'warning';
    }

    public function requiresFunding(): bool
    {
        return true;
    }
}

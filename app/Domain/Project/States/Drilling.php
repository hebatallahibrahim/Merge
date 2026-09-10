<?php

declare(strict_types=1);

namespace App\Domain\Project\States;

/** Requires the drilling report before it can advance. */
final class Drilling extends ProjectState
{
    public static string $name = 'drilling';

    public function label(): string
    {
        return 'Drilling';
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

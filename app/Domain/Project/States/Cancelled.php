<?php

declare(strict_types=1);

namespace App\Domain\Project\States;

/** Funds reallocated to another project, with the reason recorded. */
final class Cancelled extends ProjectState
{
    public static string $name = 'cancelled';

    public function label(): string
    {
        return 'Cancelled';
    }

    public function color(): string
    {
        return 'danger';
    }

    public function isTerminal(): bool
    {
        return true;
    }
}

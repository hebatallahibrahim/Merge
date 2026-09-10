<?php

declare(strict_types=1);

namespace App\Domain\Project\States;

/**
 * Reports approved and financial obligations settled. Remains available
 * for historical reporting and audit.
 */
final class Closed extends ProjectState
{
    public static string $name = 'closed';

    public function label(): string
    {
        return 'Closed';
    }

    public function color(): string
    {
        return 'success';
    }

    public function isTerminal(): bool
    {
        return true;
    }
}

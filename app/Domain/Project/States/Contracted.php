<?php

declare(strict_types=1);

namespace App\Domain\Project\States;

/**
 * Terms agreed and the price locked. Later base-price changes must not
 * alter this project.
 */
final class Contracted extends ProjectState
{
    public static string $name = 'contracted';

    public function label(): string
    {
        return 'Contracted';
    }

    public function color(): string
    {
        return 'warning';
    }

}

<?php

declare(strict_types=1);

namespace App\Domain\Project\Exceptions;

use DomainException;

/** The donor's choose-location email could not be sent, or its answer taken. */
final class LocationRequestRefused extends DomainException
{
    public static function alreadyPlaced(): self
    {
        return new self('This well already has its location, so there is nothing for the donor to choose.');
    }

    public static function closed(string $reason): self
    {
        return new self(match ($reason) {
            'used' => 'This link has already been used.',
            'expired' => 'This link has expired.',
            default => 'The location for this well has already been chosen.',
        });
    }

    public static function countryNotOffered(): self
    {
        return new self('That country is not one of the choices for this well.');
    }
}

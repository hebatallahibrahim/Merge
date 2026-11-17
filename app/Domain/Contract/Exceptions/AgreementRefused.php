<?php

declare(strict_types=1);

namespace App\Domain\Contract\Exceptions;

use DomainException;

/** A well's agreement cannot be accepted or changed as asked. */
final class AgreementRefused extends DomainException
{
    public static function notThePartner(): self
    {
        return new self('Only the partner named in this agreement can accept it.');
    }

    public static function alreadyAccepted(string $when): self
    {
        return new self("This agreement was already accepted on {$when}.");
    }

    /** @param  list<string>  $missing */
    public static function incomplete(array $missing): self
    {
        return new self('The agreement is not ready to accept. Still missing: '.implode(', ', $missing).'.');
    }

    public static function nameRequired(): self
    {
        return new self('Type your full name to accept the agreement.');
    }
}

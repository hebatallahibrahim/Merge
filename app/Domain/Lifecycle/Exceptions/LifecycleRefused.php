<?php

declare(strict_types=1);

namespace App\Domain\Lifecycle\Exceptions;

use DomainException;

final class LifecycleRefused extends DomainException
{
    public static function notManual(): self
    {
        return new self('This step is completed by the system from what is recorded; it cannot be ticked by hand.');
    }

    public static function notAuthorised(string $role): self
    {
        return new self("Only {$role} or an Administrator can tick this step.");
    }

    public static function archived(): self
    {
        return new self('The project is archived. Reopen it to change its lifecycle.');
    }
}

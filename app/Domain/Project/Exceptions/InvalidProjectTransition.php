<?php

declare(strict_types=1);

namespace App\Domain\Project\Exceptions;

use DomainException;

final class InvalidProjectTransition extends DomainException
{
    public static function locationRequired(): self
    {
        return new self('A project cannot be assigned until its country has been resolved.');
    }

    public static function notActiveInCountry(string $implementer, string $country): self
    {
        return new self("{$implementer} is not registered to work in {$country}.");
    }

    public static function noPriceAgreement(string $implementer, string $type): self
    {
        return new self("{$implementer} has no agreement in force covering {$type} at this location.");
    }

    public static function notFinanciallyReady(string $status): self
    {
        return new self("Execution requires funding to reach the agreed threshold. Current status: {$status}.");
    }

    public static function notTechnicallyApproved(): self
    {
        return new self('Execution requires the outstanding engineering approvals to be signed off first.');
    }

    public static function notAuthorisedForGate(string $gate): self
    {
        return new self("Your role cannot sign off {$gate}.");
    }

    /**
     * Worded as a reminder rather than a refusal: these stages happen
     * outside the system, so the likely cause is that nobody noted them.
     */
    public static function outcomesUnrecorded(string $stages): self
    {
        return new self(
            "Not yet recorded: {$stages}. Mark these as done before closing the project."
        );
    }

    public static function deliverablesOutstanding(string $stage): self
    {
        return new self("Required deliverables for {$stage} have not all been submitted and accepted.");
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Donation\Exceptions;

use DomainException;

/** An email to a donor, or a note about one, that cannot be recorded. */
final class DonorCommunicationRefused extends DomainException
{
    public static function notAuthorised(): self
    {
        return new self('Only Donor Care and the staff who run projects write to donors.');
    }

    public static function noAddress(): self
    {
        return new self('There is no email address to send to. Add the donor\'s email first.');
    }

    public static function notThisGift(): self
    {
        return new self('That project, document or draft does not belong to this donation.');
    }

    public static function alreadySent(): self
    {
        return new self('This email has already been sent.');
    }
}

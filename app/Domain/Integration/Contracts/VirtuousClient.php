<?php

declare(strict_types=1);

namespace App\Domain\Integration\Contracts;

/**
 * The outbound side of the integration.
 *
 * An interface rather than a concrete class because the CRM API has no
 * sandbox: every call with a valid key touches live donor data. A fake
 * implementation is the only safe way to test, and this is what makes
 * one possible.
 */
interface VirtuousClient
{
    /** Update the custom fields on a CRM project record. */
    public function updateProject(int $projectId, array $fields): array;

    /** Raise a task for a named user, e.g. Donor Care on completion. */
    public function createTask(int $contactId, string $subject, string $description, ?string $ownerId = null): array;

    public function getGift(int $giftId): array;

    public function getContact(int $contactId): array;
}

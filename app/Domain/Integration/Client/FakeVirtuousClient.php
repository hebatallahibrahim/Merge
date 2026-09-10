<?php

declare(strict_types=1);

namespace App\Domain\Integration\Client;

use App\Domain\Integration\Contracts\VirtuousClient;

/**
 * Records calls instead of making them.
 *
 * Because the CRM has no sandbox, this is the development and test
 * environment. Bind it in a service provider for any environment that
 * should not touch live donor data.
 */
final class FakeVirtuousClient implements VirtuousClient
{
    /** @var array<int, array{method: string, arguments: array}> */
    public array $calls = [];

    public function updateProject(int $projectId, array $fields): array
    {
        $this->calls[] = ['method' => 'updateProject', 'arguments' => compact('projectId', 'fields')];

        return ['id' => $projectId] + $fields;
    }

    public function createTask(int $contactId, string $subject, string $description, ?string $ownerId = null): array
    {
        $this->calls[] = ['method' => 'createTask', 'arguments' => compact('contactId', 'subject', 'description', 'ownerId')];

        return ['id' => random_int(1, 99999), 'subject' => $subject];
    }

    public function getGift(int $giftId): array
    {
        $this->calls[] = ['method' => 'getGift', 'arguments' => compact('giftId')];

        return ['id' => $giftId, 'amount' => 0];
    }

    public function getContact(int $contactId): array
    {
        $this->calls[] = ['method' => 'getContact', 'arguments' => compact('contactId')];

        return ['id' => $contactId];
    }

    public function calledMethod(string $method): bool
    {
        return collect($this->calls)->contains(fn (array $c) => $c['method'] === $method);
    }
}

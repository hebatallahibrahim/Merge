<?php

declare(strict_types=1);

namespace App\Domain\Integration\Client;

use App\Domain\Integration\Contracts\VirtuousClient;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Talks to the live CRM.
 *
 * Server side only. The API does not support cross-origin requests on
 * authenticated endpoints, and the key must never reach a browser.
 */
final class HttpVirtuousClient implements VirtuousClient
{
    public function updateProject(int $projectId, array $fields): array
    {
        return $this->request()
            ->patch("/api/Project/{$projectId}", $fields)
            ->throw()
            ->json() ?? [];
    }

    public function createTask(
        int $contactId,
        string $subject,
        string $description,
        ?string $ownerId = null,
    ): array {
        return $this->request()
            ->post('/api/Task', array_filter([
                'contactId' => $contactId,
                'subject' => $subject,
                'description' => $description,
                'ownerId' => $ownerId ?? config('services.virtuous.donor_care_user_id'),
            ]))
            ->throw()
            ->json() ?? [];
    }

    public function getGift(int $giftId): array
    {
        return $this->request()->get("/api/Gift/{$giftId}")->throw()->json() ?? [];
    }

    public function getContact(int $contactId): array
    {
        return $this->request()->get("/api/Contact/{$contactId}")->throw()->json() ?? [];
    }

    private function request(): PendingRequest
    {
        $key = config('services.virtuous.api_key');

        if (empty($key)) {
            throw new RuntimeException('No Virtuous API key configured.');
        }

        return Http::baseUrl(config('services.virtuous.base_url'))
            ->withToken($key)
            ->acceptJson()
            ->timeout(20)
            // The published rate limit differs between sources, so back
            // off rather than assume a number.
            ->retry(3, 500, throw: false);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Integration\Models\VirtuousWebhookEvent;
use App\Jobs\ProcessVirtuousGift;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Receives gift notifications from Virtuous.
 *
 * The endpoint does as little as possible: verify, store, acknowledge.
 * Everything else happens on a queue. A webhook sender that waits for
 * business logic will time out and retry, and the retry will arrive
 * before the first attempt has finished.
 */
class VirtuousWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $raw = $request->getContent();
        $signature = $request->header('X-Virtuous-Signature');

        $valid = $this->signatureIsValid($raw, $signature);

        if (! $valid) {
            // Logged rather than silently dropped: a run of invalid
            // signatures usually means a rotated secret, not an attack.
            VirtuousWebhookEvent::create([
                'event_type' => 'unknown',
                'payload' => ['raw' => $raw],
                'signature' => $signature,
                'signature_valid' => false,
                'processing_status' => VirtuousWebhookEvent::IGNORED,
                'error' => 'Signature verification failed.',
                'received_at' => now(),
            ]);

            return response()->json(['error' => 'Invalid signature'], 401);
        }

        $payload = json_decode($raw, true) ?? [];
        $eventId = $payload['eventId'] ?? $payload['EventId'] ?? null;

        // Virtuous retries up to five times over twenty-four hours, so
        // the same gift can arrive more than once.
        if ($eventId !== null && VirtuousWebhookEvent::where('event_id', $eventId)->exists()) {
            return response()->json(['status' => 'duplicate ignored'], 200);
        }

        $event = VirtuousWebhookEvent::create([
            'event_id' => $eventId,
            'event_type' => $payload['eventType'] ?? $payload['EventType'] ?? 'unknown',
            'object_id' => $payload['objectId'] ?? $payload['ObjectId'] ?? null,
            'payload' => $payload,
            'signature' => $signature,
            'signature_valid' => true,
            'received_at' => now(),
        ]);

        ProcessVirtuousGift::dispatch($event);

        return response()->json(['status' => 'accepted'], 200);
    }

    /**
     * HMAC-SHA256 over the raw body using the shared secret, Base64
     * encoded. Compared in constant time.
     */
    private function signatureIsValid(string $raw, ?string $signature): bool
    {
        $secret = config('services.virtuous.webhook_secret');

        if (empty($secret)) {
            // No secret configured yet. Accept during setup so the first
            // real payload can be inspected, but never in production.
            return ! app()->environment('production');
        }

        if (empty($signature)) {
            return false;
        }

        $expected = base64_encode(hash_hmac('sha256', $raw, $secret, true));

        return hash_equals($expected, $signature);
    }
}

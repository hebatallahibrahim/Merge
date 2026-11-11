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
                // Cut short: nobody has vouched for this body, and the
                // signature column holds 255 characters.
                'payload' => ['raw' => mb_strcut($raw, 0, 2000)],
                'signature' => $signature === null ? null : mb_strcut($signature, 0, 255),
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
        $earlier = $eventId !== null ? VirtuousWebhookEvent::where('event_id', $eventId)->first() : null;

        if ($earlier !== null) {
            // A delivery whose processing failed is tried again when it
            // comes back: answering "duplicate" lost the gift for good.
            if ($earlier->processing_status === VirtuousWebhookEvent::FAILED) {
                ProcessVirtuousGift::dispatch($earlier);

                return response()->json(['status' => 'retrying'], 200);
            }

            return response()->json(['status' => 'duplicate ignored'], 200);
        }

        $event = VirtuousWebhookEvent::create([
            'event_id' => $eventId,
            'event_type' => $payload['eventType'] ?? $payload['EventType'] ?? 'unknown',
            'object_id' => $payload['objectId'] ?? $payload['ObjectId'] ?? null,
            'payload' => $payload,
            'signature' => $signature === null ? null : mb_strcut($signature, 0, 255),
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
            // No secret configured. Accepted only on a developer's machine
            // and in tests: a staging or demo site is on the internet, and
            // an unsigned gift there would open wells for anyone who asks.
            return app()->environment('local', 'testing');
        }

        if (empty($signature)) {
            return false;
        }

        $expected = base64_encode(hash_hmac('sha256', $raw, $secret, true));

        return hash_equals($expected, $signature);
    }
}

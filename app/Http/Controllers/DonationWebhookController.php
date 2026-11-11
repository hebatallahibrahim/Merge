<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Integration\Models\DonationWebhookEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Receives donation notifications from CharityStack, where the forms on
 * baitulmaal.org/donate are hosted.
 *
 * It only verifies, stores and acknowledges: nothing here opens a
 * donation or a project yet. The deliveries are kept so the real
 * payload can be read before the processing is written against it.
 *
 * This was first installed by hand on the live server and is kept as it
 * ran there, so what CharityStack already sends keeps being accepted.
 */
class DonationWebhookController extends Controller
{
    /** How far the sender's clock may be from ours, in seconds. */
    private const TOLERANCE = 300;

    public function __invoke(Request $request): JsonResponse
    {
        $raw = $request->getContent();
        $secret = (string) config('charitystack.webhook_secret');
        $signature = (string) $request->header('X-Webhook-Signature', '');
        $timestamp = (string) $request->header('X-Webhook-Timestamp', '');
        $deliveryId = $request->header('X-Webhook-ID');

        // No secret means nobody can be told apart from CharityStack, so
        // nothing is accepted, on any site.
        if ($secret === '' || $signature === '' || $timestamp === '') {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        // Sent in seconds or in milliseconds.
        $sentAt = (int) $timestamp;
        if ($sentAt > 9999999999) {
            $sentAt = intdiv($sentAt, 1000);
        }

        // The timestamp is part of what is signed, so an old delivery
        // captured on the way cannot be sent again later.
        if (abs(time() - $sentAt) > self::TOLERANCE) {
            return response()->json(['message' => 'Expired'], 401);
        }

        $given = str_starts_with($signature, 'sha256=') ? substr($signature, 7) : $signature;
        $expected = hash_hmac('sha256', $timestamp.'.'.$raw, $secret);

        if (! hash_equals($expected, $given)) {
            Log::warning('CharityStack webhook: invalid signature', ['delivery_id' => $deliveryId]);

            return response()->json(['message' => 'Unauthorized'], 401);
        }

        if ($deliveryId && DonationWebhookEvent::where('delivery_id', $deliveryId)->exists()) {
            return response()->json(['message' => 'Already received'], 200);
        }

        $payload = json_decode($raw, true);

        DonationWebhookEvent::create([
            'provider' => 'charitystack',
            'delivery_id' => $deliveryId,
            'event_type' => is_array($payload) ? ($payload['event'] ?? $payload['type'] ?? null) : null,
            'status' => 'pending',
            'payload' => is_array($payload) ? $payload : ['raw' => $raw],
            'headers' => [
                'X-Webhook-ID' => $deliveryId,
                'X-Webhook-Timestamp' => $timestamp,
            ],
        ]);

        return response()->json(['message' => 'Received'], 200);
    }
}

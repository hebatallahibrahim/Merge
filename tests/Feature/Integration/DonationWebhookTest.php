<?php

declare(strict_types=1);

namespace Tests\Feature\Integration;

use App\Domain\Donation\Models\Donation;
use App\Domain\Integration\Models\DonationWebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The CharityStack donation webhook, as it was installed on the live
 * server before it was in the codebase (added here 11 November 2026).
 * It stores what arrives and nothing more.
 */
class DonationWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-signing-secret';

    protected function setUp(): void
    {
        parent::setUp();

        config(['charitystack.webhook_secret' => self::SECRET]);
    }

    /** @param  array<string, mixed>  $payload */
    private function deliver(array $payload, ?string $id = 'dlv-1', ?int $sentAt = null, ?string $secret = self::SECRET, bool $prefixed = true): TestResponse
    {
        $raw = (string) json_encode($payload);
        $timestamp = (string) ($sentAt ?? time());
        $signature = hash_hmac('sha256', $timestamp.'.'.$raw, (string) $secret);

        return $this->call('POST', '/api/webhooks/donations', [], [], [], array_filter([
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => ($prefixed ? 'sha256=' : '').$signature,
            'HTTP_X_WEBHOOK_TIMESTAMP' => $timestamp,
            'HTTP_X_WEBHOOK_ID' => $id,
        ], fn ($value): bool => $value !== null), $raw);
    }

    public function test_a_signed_delivery_is_stored_as_it_arrived(): void
    {
        $this->deliver(['event' => 'donation.created', 'amount' => 290])
            ->assertOk()->assertJson(['message' => 'Received']);

        $event = DonationWebhookEvent::sole();
        $this->assertSame('charitystack', $event->provider);
        $this->assertSame('dlv-1', $event->delivery_id);
        $this->assertSame('donation.created', $event->event_type);
        $this->assertSame('pending', $event->status);
        $this->assertSame(290, $event->payload['amount']);

        // Stored only: turning it into a donation is not written yet.
        $this->assertSame(0, Donation::count());
    }

    public function test_the_signature_is_accepted_with_or_without_its_prefix(): void
    {
        $this->deliver(['event' => 'donation.created'], prefixed: false)->assertOk();

        $this->assertSame(1, DonationWebhookEvent::count());
    }

    public function test_the_same_delivery_is_kept_once(): void
    {
        $this->deliver(['event' => 'donation.created'])->assertOk();
        $this->deliver(['event' => 'donation.created'])->assertOk()->assertJson(['message' => 'Already received']);

        $this->assertSame(1, DonationWebhookEvent::count());
    }

    public function test_a_timestamp_in_milliseconds_is_read(): void
    {
        $this->deliver(['event' => 'donation.created'], sentAt: time() * 1000)->assertOk();
    }

    public function test_a_wrong_signature_is_refused(): void
    {
        $this->deliver(['event' => 'donation.created'], secret: 'someone-else')->assertStatus(401);

        $this->assertSame(0, DonationWebhookEvent::count());
    }

    public function test_an_old_delivery_cannot_be_sent_again(): void
    {
        $this->deliver(['event' => 'donation.created'], sentAt: time() - 3600)
            ->assertStatus(401)->assertJson(['message' => 'Expired']);

        $this->assertSame(0, DonationWebhookEvent::count());
    }

    public function test_nothing_is_accepted_when_no_secret_is_set(): void
    {
        config(['charitystack.webhook_secret' => null]);

        $this->deliver(['event' => 'donation.created'], secret: '')->assertStatus(401);
        $this->postJson('/api/webhooks/donations', ['event' => 'donation.created'])->assertStatus(401);

        $this->assertSame(0, DonationWebhookEvent::count());
    }
}

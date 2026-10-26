<?php

declare(strict_types=1);

namespace App\Domain\Donation\Support;

use App\Domain\Donation\Models\Donation;
use App\Domain\Integration\Models\VirtuousWebhookEvent;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Sponsorship\Models\SponsorshipItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A pretend gift, for showing the flow from gift to closed well.
 *
 * It is shaped like a Virtuous gift notification and goes through the
 * same processing, so what it shows is what a real gift does. It carries
 * no Virtuous gift ID, so nothing about it is ever pushed to the CRM. Its
 * donor name starts with DEMO and its event ID with demo-, which is how
 * test gifts are found again and removed.
 */
final class TestGift
{
    public const DONOR_PREFIX = 'DEMO';

    public const EVENT_PREFIX = 'demo-';

    /** @return array<string, mixed> */
    public static function payload(
        SponsorshipItem $item,
        int $quantity = 1,
        string $donor = 'Test Donor',
        ?string $dedication = null,
        ?float $amount = null,
    ): array {
        $quantity = max(1, $quantity);

        return [
            'eventId' => self::EVENT_PREFIX.now()->format('YmdHis').'-'.random_int(1000, 9999),
            'eventType' => 'Gift.Created',
            // No gift "id" on purpose: the CRM is never called for a test.
            'isTest' => true,
            'contactName' => self::DONOR_PREFIX.' - '.$donor,
            'amount' => $amount ?? (float) $item->donor_price * $quantity,
            'currency' => 'USD',
            'quantity' => $quantity,
            'giftDate' => now()->toDateString(),
            'notes' => $dedication,
            'designation' => ['name' => $item->external_name],
        ];
    }

    /** @param  array<string, mixed>  $payload */
    public static function isTest(array $payload): bool
    {
        return ($payload['isTest'] ?? false) === true;
    }

    /**
     * A well item covering several countries, so the country is chosen by
     * hand, one of them Pakistan, the only country with agreed rates so far.
     */
    public static function defaultItem(): ?SponsorshipItem
    {
        $active = SponsorshipItem::where('is_active', true)->where('creates_project', true);
        $pakistan = Country::where('iso_code', 'PK')->value('id');

        return (clone $active)
            ->whereHas('countries', fn ($q) => $q->whereKey($pakistan))
            ->has('countries', '>', 1)
            ->orderBy('donor_price')
            ->first()
            ?? $active->orderBy('donor_price')->first();
    }

    public static function isTestDonation(?Donation $donation): bool
    {
        return $donation !== null
            && $donation->virtuous_gift_id === null
            && str_starts_with((string) $donation->donor_name, self::DONOR_PREFIX.' - ');
    }

    /** @return Builder<Donation> */
    public static function donations()
    {
        return Donation::where('donor_name', 'like', self::DONOR_PREFIX.' - %')
            ->whereNull('virtuous_gift_id');
    }

    /** Removes every test gift and the projects it opened. Returns how many gifts. */
    public static function removeAll(): int
    {
        $ids = self::donations()->pluck('id');

        DB::transaction(function () use ($ids) {
            // Contracts, stages, documents, payments and history go with
            // their project.
            Project::whereIn('donation_id', $ids)->delete();
            Donation::whereKey($ids)->delete();
            VirtuousWebhookEvent::where('event_id', 'like', self::EVENT_PREFIX.'%')->delete();
        });

        return $ids->count();
    }
}

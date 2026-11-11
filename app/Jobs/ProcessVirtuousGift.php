<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Donation\Models\Donation;
use App\Domain\Donation\Support\TestGift;
use App\Domain\Integration\Models\VirtuousWebhookEvent;
use App\Domain\Project\Actions\CreateProjectsFromDonation;
use App\Domain\Project\Models\Country;
use App\Domain\Sponsorship\Models\SponsorshipItem;
use App\Notifications\TeamNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Turns a stored gift notification into a donation and its projects.
 *
 * Runs off the request so a slow or failing step never causes Virtuous
 * to time out and redeliver.
 */
class ProcessVirtuousGift implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** The most wells one gift line can open. */
    public const MAX_QUANTITY = 50;

    public function __construct(public VirtuousWebhookEvent $event) {}

    public function handle(CreateProjectsFromDonation $createProjects, TeamNotifier $notifier): void
    {
        $payload = $this->event->payload;

        // An empty or blank ID is no ID: matched as "" it made every
        // such gift overwrite the previous one.
        $giftId = $payload['id'] ?? $payload['Id'] ?? null;
        if (is_string($giftId) && trim($giftId) === '') {
            $giftId = null;
        }

        // A retry ($tries = 3) or a second dispatch after the work has
        // committed must not run it again for a gift without an ID: there
        // is nothing to match on, so it would open its projects twice. A
        // gift with an ID is matched on it, so running again only
        // refreshes the donation.
        if ($giftId === null && $this->event->fresh()?->processing_status === VirtuousWebhookEvent::PROCESSED) {
            return;
        }

        if (! str_contains(strtolower($this->event->event_type), 'gift')) {
            $this->event->markIgnored('Not a gift event.');

            return;
        }

        // Filled inside the transaction, announced only once it has committed.
        $announce = null;

        try {
            DB::transaction(function () use ($payload, $giftId, $createProjects, $notifier, &$announce) {
                // Re-read under a lock so two workers holding the same
                // event cannot both get past the check above.
                $current = VirtuousWebhookEvent::whereKey($this->event->getKey())->lockForUpdate()->first();
                if ($giftId === null && $current?->processing_status === VirtuousWebhookEvent::PROCESSED) {
                    return;
                }

                $designation = $this->designationName($payload);
                $item = $designation !== null
                    ? SponsorshipItem::where('external_name', $designation)->first()
                    : null;

                // An unrecognised designation is held rather than
                // guessed at, so someone can classify it by hand.
                if ($item === null) {
                    $announce = fn () => $notifier->giftNotMatched(
                        $designation,
                        $payload['contactName'] ?? $payload['ContactName'] ?? null,
                        isset($payload['amount']) || isset($payload['Amount'])
                            ? (float) ($payload['amount'] ?? $payload['Amount']) : null,
                    );

                    $this->event->markIgnored(
                        'Designation not matched to a catalogue item: '.($designation ?? 'none')
                    );

                    return;
                }

                // Matched on the gift ID so a redelivery updates rather than
                // duplicates. A gift without one is always new: matching on
                // a null ID would overwrite a donation entered by hand.
                $donation = ($giftId !== null
                    ? Donation::firstOrNew(['virtuous_gift_id' => $giftId])
                    : new Donation)->fill([
                        'virtuous_contact_id' => $payload['contactId'] ?? $payload['ContactId'] ?? null,
                        'donor_name' => $payload['contactName'] ?? $payload['ContactName'] ?? null,
                        'sponsorship_item_id' => $item->getKey(),
                        // Each unit opens a project, so a mistyped quantity
                        // must not open hundreds; anything unreadable is one.
                        'quantity' => min(self::MAX_QUANTITY, max(1, (int) ($payload['quantity'] ?? 1))),
                        'amount' => (float) ($payload['amount'] ?? $payload['Amount'] ?? 0),
                        'currency' => $payload['currency'] ?? 'USD',
                        'is_recurring' => (bool) ($payload['isRecurring'] ?? false),
                        'dedication' => $payload['notes'] ?? null,
                        'received_at' => $payload['giftDate'] ?? now(),
                    ]);

                // A redelivered gift keeps the reference it was given.
                $donation->reference ??= $this->nextReference();
                $donation->save();

                // Virtuous can deliver the same gift again. Only the first
                // delivery opens projects and is news; a redelivery just
                // refreshes the donation.
                if (! $donation->wasRecentlyCreated) {
                    return;
                }

                // Where the item names exactly one country, the
                // destination is already known and no manual assignment
                // is needed.
                $country = $item->hasSingleCountry() ? $item->countries()->first() : null;

                // A test gift can say the donor chose a country. Real gifts
                // carry no such field yet, so this is never read for them.
                if ($country === null && ($country = TestGift::preferredCountry($payload)) !== null) {
                    $donation->forceFill(['preferred_country_id' => $country->getKey()])->save();
                }

                // A test gift can also say the donor chose none, so the
                // wells wait for Choose location whatever the item names.
                $unplaced = TestGift::leavesUnplaced($payload);

                $projects = $createProjects->handle($donation, $unplaced ? null : $country, place: ! $unplaced);

                $announce = fn () => $notifier->giftReceived($donation, $projects);
            });

            if ($announce !== null) {
                $announce();
            }

            if ($this->event->processing_status !== VirtuousWebhookEvent::IGNORED) {
                $this->event->markProcessed();
            }
        } catch (Throwable $e) {
            $this->event->markFailed($e->getMessage());

            throw $e;
        }
    }

    /**
     * DON-{year}-{sequence}, continuing after the highest number held for
     * this year. Counting rows broke twice: removing test donations made
     * the count land on a reference still in use, and counting by gift
     * date put a late-December gift's number back in play in January.
     * Called inside the transaction, so the lock holds until the save.
     */
    private function nextReference(): string
    {
        $prefix = sprintf('DON-%d-', now()->year);
        $pattern = '/^'.preg_quote($prefix, '/').'(\d{5})$/';

        $last = Donation::where('reference', 'like', $prefix.'%')
            ->lockForUpdate()
            ->pluck('reference')
            ->map(fn (string $reference): int => preg_match($pattern, $reference, $m) === 1 ? (int) $m[1] : 0)
            ->max() ?? 0;

        return sprintf('%s%05d', $prefix, $last + 1);
    }

    private function designationName(array $payload): ?string
    {
        return $payload['designation']['name']
            ?? $payload['designations'][0]['name']
            ?? $payload['projectName']
            ?? null;
    }

    public function failed(Throwable $e): void
    {
        $this->event->markFailed($e->getMessage());
    }
}

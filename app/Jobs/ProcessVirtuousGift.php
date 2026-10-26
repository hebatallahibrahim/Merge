<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Donation\Models\Donation;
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

    public function __construct(public VirtuousWebhookEvent $event) {}

    public function handle(CreateProjectsFromDonation $createProjects, TeamNotifier $notifier): void
    {
        $payload = $this->event->payload;

        if (! str_contains(strtolower($this->event->event_type), 'gift')) {
            $this->event->markIgnored('Not a gift event.');

            return;
        }

        // Filled inside the transaction, announced only once it has committed.
        $announce = null;

        try {
            DB::transaction(function () use ($payload, $createProjects, $notifier, &$announce) {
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
                $giftId = $payload['id'] ?? $payload['Id'] ?? null;
                $donation = ($giftId !== null
                    ? Donation::firstOrNew(['virtuous_gift_id' => $giftId])
                    : new Donation)->fill([
                        'virtuous_contact_id' => $payload['contactId'] ?? $payload['ContactId'] ?? null,
                        'donor_name' => $payload['contactName'] ?? $payload['ContactName'] ?? null,
                        'sponsorship_item_id' => $item->getKey(),
                        'quantity' => max(1, (int) ($payload['quantity'] ?? 1)),
                        'amount' => (float) ($payload['amount'] ?? $payload['Amount'] ?? 0),
                        'currency' => $payload['currency'] ?? 'USD',
                        'is_recurring' => (bool) ($payload['isRecurring'] ?? false),
                        'dedication' => $payload['notes'] ?? null,
                        'received_at' => $payload['giftDate'] ?? now(),
                    ]);

                // A redelivered gift keeps the reference it was given.
                $donation->reference ??= 'DON-'.now()->year.'-'.str_pad(
                    (string) (Donation::whereYear('received_at', now()->year)->count() + 1),
                    5, '0', STR_PAD_LEFT
                );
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

                $projects = $createProjects->handle($donation, $country);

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

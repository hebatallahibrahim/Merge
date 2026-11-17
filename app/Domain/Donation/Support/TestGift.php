<?php

declare(strict_types=1);

namespace App\Domain\Donation\Support;

use App\Domain\Donation\Models\Donation;
use App\Domain\Integration\Models\VirtuousWebhookEvent;
use App\Domain\Payment\Models\ProjectPayment;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Sponsorship\Models\SponsorshipItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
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
        ?Country $country = null,
        string $currency = 'USD',
        bool $recurring = false,
        bool $unplaced = false,
    ): array {
        $quantity = max(1, $quantity);

        return [
            'eventId' => self::EVENT_PREFIX.now()->format('YmdHis').'-'.random_int(1000, 9999),
            'eventType' => 'Gift.Created',
            // No gift "id" on purpose: the CRM is never called for a test.
            'isTest' => true,
            'contactName' => self::DONOR_PREFIX.' - '.$donor,
            'amount' => $amount ?? (float) $item->donor_price * $quantity,
            'currency' => $currency,
            'isRecurring' => $recurring,
            'quantity' => $quantity,
            'giftDate' => now()->toDateString(),
            'notes' => $dedication,
            'designation' => ['name' => $item->external_name],
            // The country the pretend donor chose, or none, so both routes
            // can be tried: a well placed at once, or one that waits for
            // Choose location (or Send choose location).
            'preferredCountryId' => $country?->getKey(),
            // "No country chosen" has to mean it, even for an item that
            // names one country: most items on the form do, and placing
            // those anyway left no way to try the choose-location route.
            'leaveUnplaced' => $unplaced && $country === null,
        ];
    }

    /** Whether a test gift asked for its wells to wait for a location. */
    public static function leavesUnplaced(array $payload): bool
    {
        return self::isTest($payload) && ($payload['leaveUnplaced'] ?? false) === true;
    }

    /** The country a test gift asked for, if it asked for one. */
    public static function preferredCountry(array $payload): ?Country
    {
        $id = self::isTest($payload) ? ($payload['preferredCountryId'] ?? null) : null;

        return $id !== null ? Country::where('is_active', true)->find($id) : null;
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

    /**
     * Exactly the donations isTestDonation() accepts.
     *
     * LIKE narrows the search, but it ignores case on SQLite and on
     * MySQL's usual collations, so "demo - Charity Run" matched here while
     * every other screen treated it as real. The exact, case-sensitive
     * test is applied in PHP so both databases agree with isTestDonation().
     *
     * @return Builder<Donation>
     */
    public static function donations(): Builder
    {
        return Donation::whereKey(self::testDonationIds());
    }

    /** @return Collection<int, int> */
    private static function testDonationIds(): Collection
    {
        return Donation::where('donor_name', 'like', self::DONOR_PREFIX.' - %')
            ->whereNull('virtuous_gift_id')
            ->get(['id', 'donor_name', 'virtuous_gift_id'])
            ->filter(fn (Donation $donation): bool => self::isTestDonation($donation))
            ->pluck('id')
            ->values();
    }

    /** Removes every test gift it safely can, with the projects it opened. Returns how many gifts. */
    public static function removeAll(): int
    {
        return self::remove()['donations'];
    }

    /**
     * Removes test gifts, their projects and the notifications about them.
     *
     * A test project that real data now points at is left in place rather
     * than erased from under it: a real project's funds reallocated to it,
     * or a real payment recorded against its gift. Deleting those would
     * either fail on the foreign key or (for reallocations) silently blank
     * where a real gift's money went. They are reported so someone can
     * untangle them by hand.
     *
     * @return array{donations: int, projects: int, notifications: int, skipped_donations: int, skipped_projects: list<string>}
     */
    public static function remove(): array
    {
        return DB::transaction(function (): array {
            $donationIds = self::testDonationIds();
            $skipped = collect();

            // Keeping one gift keeps its projects, which can in turn hold
            // another test project in place, so repeat until nothing changes.
            do {
                $projectIds = Project::whereIn('donation_id', $donationIds)->pluck('id');

                $heldByReallocation = Project::whereNotIn('id', $projectIds)
                    ->whereIn('reallocated_to_project_id', $projectIds)
                    ->pluck('reallocated_to_project_id');

                $blocked = Project::whereIn('id', $heldByReallocation)->pluck('donation_id')
                    ->merge(ProjectPayment::whereNotIn('project_id', $projectIds)
                        ->whereIn('donation_id', $donationIds)
                        ->pluck('donation_id'))
                    ->filter()
                    ->unique();

                $skipped = $skipped->merge($blocked);
                $donationIds = $donationIds->diff($blocked)->values();
            } while ($blocked->isNotEmpty());

            $projects = Project::whereIn('donation_id', $donationIds)->get(['id', 'project_id']);
            $removedKeys = $projects->map(fn (Project $p): string => (string) $p->getRouteKey())->all();
            $keptKeys = Project::whereIn('donation_id', $skipped)->get()
                ->map(fn (Project $p): string => (string) $p->getRouteKey())->all();

            $notifications = self::removeNotifications($removedKeys, $keptKeys);

            // Contracts, stages, documents, payments and history go with
            // their project.
            Project::whereKey($projects->modelKeys())->delete();
            Donation::whereKey($donationIds)->delete();

            // Case-sensitive for the same reason as the donations.
            $events = VirtuousWebhookEvent::where('event_id', 'like', self::EVENT_PREFIX.'%')->get(['id', 'event_id'])
                ->filter(fn (VirtuousWebhookEvent $e): bool => str_starts_with((string) $e->event_id, self::EVENT_PREFIX));
            VirtuousWebhookEvent::whereKey($events->modelKeys())->delete();

            return [
                'donations' => $donationIds->count(),
                'projects' => $projects->count(),
                'notifications' => $notifications,
                'skipped_donations' => $skipped->unique()->count(),
                'skipped_projects' => Project::whereIn('donation_id', $skipped)->pluck('project_id')->all(),
            ];
        });
    }

    /**
     * The bell would otherwise keep "TEST ·" entries whose button opens a
     * project that no longer exists. Notifications about a test project
     * that had to be kept stay, since that project is still there.
     *
     * @param  list<string>  $removedKeys  Route keys of the projects being removed.
     * @param  list<string>  $keptKeys  Route keys of test projects being kept.
     */
    private static function removeNotifications(array $removedKeys, array $keptKeys): int
    {
        $doomed = [];

        DB::table('notifications')
            ->where(fn ($q) => $q->where('data', 'like', '%TEST%')->orWhere('data', 'like', '%projects%'))
            ->orderBy('id')
            ->select(['id', 'data'])
            ->chunk(500, function ($rows) use (&$doomed, $removedKeys, $keptKeys) {
                foreach ($rows as $row) {
                    $data = json_decode((string) $row->data, true);
                    if (! is_array($data)) {
                        continue;
                    }

                    $targets = collect($data['actions'] ?? [])
                        ->map(fn ($action): ?string => is_array($action) && is_string($action['url'] ?? null)
                            && preg_match('#/projects/([^/?\#]+)#', $action['url'], $m) === 1 ? $m[1] : null)
                        ->filter();

                    $isTest = str_starts_with((string) ($data['title'] ?? ''), 'TEST · ');

                    if ($targets->intersect($removedKeys)->isNotEmpty()
                        || ($isTest && $targets->intersect($keptKeys)->isEmpty())) {
                        $doomed[] = $row->id;
                    }
                }
            });

        foreach (array_chunk($doomed, 500) as $ids) {
            DB::table('notifications')->whereIn('id', $ids)->delete();
        }

        return count($doomed);
    }
}

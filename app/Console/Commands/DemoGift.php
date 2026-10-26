<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Donation\Models\Donation;
use App\Domain\Integration\Models\VirtuousWebhookEvent;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Sponsorship\Models\SponsorshipItem;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Sends the system a gift exactly as Virtuous would, for demonstrating
 * the flow from gift to closed well.
 *
 * The gift goes through the real webhook: signed with the shared secret,
 * stored, then processed. It is handled on the spot rather than queued,
 * so it appears straight away even where no queue worker runs.
 *
 * A demo gift carries no Virtuous gift ID, so nothing about it is ever
 * pushed back to the CRM. Its donor name starts with DEMO, which is how
 * --cleanup finds it again.
 */
class DemoGift extends Command
{
    public const DONOR_PREFIX = 'DEMO';

    protected $signature = 'wms:demo-gift
        {--item= : Name of the Form item the donor chose. Default: a well item covering Pakistan and other countries}
        {--quantity=1 : How many wells the gift pays for}
        {--amount= : Gift amount in USD. Default: the item price times the quantity}
        {--donor=Test Donor : Donor name, shown after "DEMO -"}
        {--dedication=In memory of a loved one : Text for the plaque}
        {--cleanup : Remove every demo gift and the projects it opened, instead of sending one}';

    protected $description = 'Send a demo gift through the Virtuous webhook, or remove demo gifts';

    public function handle(): int
    {
        return $this->option('cleanup') ? $this->cleanup() : $this->send();
    }

    private function send(): int
    {
        $item = $this->item();

        if ($item === null) {
            $this->error('No such Form item. Check the name under Reference data > Form items.');

            return self::FAILURE;
        }

        $quantity = max(1, (int) $this->option('quantity'));
        $amount = $this->option('amount') !== null
            ? (float) $this->option('amount')
            : (float) $item->donor_price * $quantity;

        $payload = [
            'eventId' => 'demo-'.now()->format('YmdHis').'-'.random_int(1000, 9999),
            'eventType' => 'Gift.Created',
            // No gift "id" on purpose: the CRM is never called for a demo.
            'contactName' => self::DONOR_PREFIX.' - '.$this->option('donor'),
            'amount' => $amount,
            'currency' => 'USD',
            'quantity' => $quantity,
            'giftDate' => now()->toDateString(),
            'notes' => $this->option('dedication'),
            'designation' => ['name' => $item->external_name],
        ];

        $before = VirtuousWebhookEvent::max('id') ?? 0;

        // Handled inside this process instead of waiting for a worker.
        config(['queue.default' => 'sync']);

        $raw = (string) json_encode($payload);
        $response = app()->handle(Request::create(
            '/api/webhooks/virtuous', 'POST', [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_VIRTUOUS_SIGNATURE' => $this->sign($raw)],
            $raw,
        ));

        if ($response->getStatusCode() !== 200) {
            $this->error("The webhook refused the gift ({$response->getStatusCode()}): ".$response->getContent());

            return self::FAILURE;
        }

        $event = VirtuousWebhookEvent::where('id', '>', $before)->latest('id')->first();
        $donation = Donation::where('donor_name', $payload['contactName'])->latest('id')->first();
        $projects = $donation ? Project::where('donation_id', $donation->getKey())->orderBy('id')->get() : collect();

        $this->info('Gift received from "Virtuous".');
        $this->table(['', ''], [
            ['Webhook', $event?->processing_status ?? '-'],
            ['Form item', $item->external_name],
            ['Donation', $donation?->reference ?? '-'],
            ['Donor', $payload['contactName']],
            ['Amount', '$'.number_format($amount, 2)],
            ['Projects', $projects->pluck('project_id')->implode(', ') ?: 'none'],
            ['Country', $projects->first()?->country?->name ?? 'not yet: assign it from Projects > Actions'],
        ]);
        $this->line('Look at the bell and the Notifications panel on the Dashboard.');

        return self::SUCCESS;
    }

    private function cleanup(): int
    {
        $donations = Donation::where('donor_name', 'like', self::DONOR_PREFIX.' - %')
            ->whereNull('virtuous_gift_id')
            ->get();

        DB::transaction(function () use ($donations) {
            // Contracts, stages, documents, payments and history go with
            // their project.
            Project::whereIn('donation_id', $donations->modelKeys())->delete();
            Donation::whereKey($donations->modelKeys())->delete();
            VirtuousWebhookEvent::where('event_id', 'like', 'demo-%')->delete();
        });

        $this->info("Removed {$donations->count()} demo gift(s) and their projects.");

        return self::SUCCESS;
    }

    private function item(): ?SponsorshipItem
    {
        $active = SponsorshipItem::where('is_active', true)->where('creates_project', true);

        if ($name = $this->option('item')) {
            return (clone $active)->where('external_name', $name)->first();
        }

        // Several countries, so the country is chosen by hand, and one of
        // them Pakistan, the only country with agreed rates so far.
        $pakistan = Country::where('iso_code', 'PK')->value('id');

        return (clone $active)
            ->whereHas('countries', fn ($q) => $q->whereKey($pakistan))
            ->has('countries', '>', 1)
            ->orderBy('donor_price')
            ->first()
            ?? $active->first();
    }

    private function sign(string $raw): ?string
    {
        $secret = config('services.virtuous.webhook_secret');

        return empty($secret) ? null : base64_encode(hash_hmac('sha256', $raw, $secret, true));
    }
}

<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Donation\Models\Donation;
use App\Domain\Donation\Support\TestGift;
use App\Domain\Integration\Models\VirtuousWebhookEvent;
use App\Domain\Project\Models\Project;
use App\Domain\Sponsorship\Models\SponsorshipItem;
use Illuminate\Console\Command;
use Illuminate\Http\Request;

/**
 * Sends the system a gift exactly as Virtuous would, for demonstrating
 * the flow from gift to closed well. Donations > Test donation does the
 * same from the screen.
 *
 * Unlike the button, this goes through the real webhook: signed with the
 * shared secret, stored, then processed. It is handled on the spot rather
 * than queued, so it appears straight away even where no worker runs.
 */
class DemoGift extends Command
{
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
            $this->error('No such Form item. Check the name under System Settings > Donation form items.');

            return self::FAILURE;
        }

        $payload = TestGift::payload(
            $item,
            (int) $this->option('quantity'),
            (string) $this->option('donor'),
            $this->option('dedication'),
            $this->option('amount') !== null ? (float) $this->option('amount') : null,
        );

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
            ['Amount', '$'.number_format((float) $payload['amount'], 2)],
            ['Projects', $projects->pluck('project_id')->implode(', ') ?: 'none'],
            ['Country', $projects->first()?->country?->name ?? 'not yet: assign it from Projects > Actions'],
        ]);
        $this->line('Look at the bell and the Notifications panel on the Dashboard.');

        return self::SUCCESS;
    }

    private function cleanup(): int
    {
        $result = TestGift::remove();

        $this->info("Removed {$result['donations']} demo gift(s) and their projects.");

        if ($result['skipped_projects'] !== []) {
            $this->warn('Kept because real records point at them: '.implode(', ', $result['skipped_projects']).'.');
        }

        return self::SUCCESS;
    }

    private function item(): ?SponsorshipItem
    {
        if ($name = $this->option('item')) {
            return SponsorshipItem::where('is_active', true)
                ->where('creates_project', true)
                ->where('external_name', $name)
                ->first();
        }

        return TestGift::defaultItem();
    }

    private function sign(string $raw): ?string
    {
        $secret = config('services.virtuous.webhook_secret');

        return empty($secret) ? null : base64_encode(hash_hmac('sha256', $raw, $secret, true));
    }
}

<?php

declare(strict_types=1);

namespace App\Mail;

use App\Domain\Donation\Models\DonorCommunication;
use App\Domain\Donation\Support\DonorEmailBody;
use App\Domain\Donation\Support\TestGift;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * An email from Donor Care to a donor, written (or edited from a template)
 * on the donation's Send Email page, with its formatting.
 */
class DonorUpdateMail extends Mailable
{
    public function __construct(public DonorCommunication $communication) {}

    public function envelope(): Envelope
    {
        $test = TestGift::isTestDonation($this->communication->donation) ? 'TEST · ' : '';

        return new Envelope(subject: $test.$this->communication->subject);
    }

    public function content(): Content
    {
        // A document kept elsewhere (a shared folder) goes as its link.
        $links = collect($this->communication->attachments ?? [])
            ->filter(fn (mixed $file): bool => is_array($file) && filled($file['url'] ?? null))
            ->map(fn (array $file): array => ['name' => $file['name'] ?? 'Document', 'url' => $file['url']])
            ->values();

        // The formatted message, with a plain-text copy for mail programs
        // that show text only.
        return new Content(
            html: 'mail.donor-update-html',
            text: 'mail.donor-update',
            with: [
                'html' => DonorEmailBody::toHtml($this->communication->body),
                'body' => DonorEmailBody::toText($this->communication->body),
                'links' => $links->all(),
                'textLinks' => $links->map(fn (array $link): string => "{$link['name']}: {$link['url']}")->all(),
            ],
        );
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return collect($this->communication->attachments ?? [])
            ->filter(fn (mixed $file): bool => is_array($file) && filled($file['path'] ?? null))
            ->map(fn (array $file): Attachment => Attachment::fromStorageDisk('local', $file['path'])
                ->as($file['name'] ?? basename($file['path'])))
            ->values()
            ->all();
    }
}

<?php

declare(strict_types=1);

namespace App\Mail;

use App\Domain\Donation\Models\DonorCommunication;
use App\Domain\Donation\Support\TestGift;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * An email from Donor Care to a donor, written (or edited from a template)
 * on the donation's page. The text is sent as typed.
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
        return new Content(text: 'mail.donor-update', with: [
            'body' => (string) $this->communication->body,
            // A document kept elsewhere (a shared folder) goes as its link.
            'links' => collect($this->communication->attachments ?? [])
                ->filter(fn (mixed $file): bool => is_array($file) && filled($file['url'] ?? null))
                ->map(fn (array $file): string => ($file['name'] ?? 'Document').': '.$file['url'])
                ->values()
                ->all(),
        ]);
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

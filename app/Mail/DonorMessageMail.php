<?php

declare(strict_types=1);

namespace App\Mail;

use App\Domain\Donation\Models\Donation;
use App\Domain\Donation\Support\TestGift;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * An email Donor Care writes to a donor, sent exactly as they wrote it.
 * Attachments are files they uploaded with it (photos, documents).
 */
class DonorMessageMail extends Mailable
{
    /** @param  list<string>  $attachmentPaths  on the local disk */
    public function __construct(
        public Donation $donation,
        public string $subjectLine,
        public string $body,
        public array $attachmentPaths = [],
    ) {}

    public function envelope(): Envelope
    {
        // A demo gift's emails say so, as the partner emails do.
        $test = TestGift::isTestDonation($this->donation) ? 'TEST · ' : '';

        return new Envelope(subject: $test.$this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.donor-message', with: ['body' => $this->body]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return array_map(
            fn (string $path): Attachment => Attachment::fromStorageDisk('local', $path),
            $this->attachmentPaths,
        );
    }
}

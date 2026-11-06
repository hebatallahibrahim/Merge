<?php

declare(strict_types=1);

namespace App\Mail;

use App\Domain\Donation\Support\TestGift;
use App\Domain\Project\Models\LocationRequest;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Asks the donor where their well should be built, with a button to choose. */
class ChooseLocationMail extends Mailable
{
    public function __construct(public LocationRequest $request) {}

    public function envelope(): Envelope
    {
        $test = TestGift::isTestDonation($this->request->project->donation) ? 'TEST · ' : '';

        return new Envelope(subject: $test.'Choose where your well will be built');
    }

    public function content(): Content
    {
        $donor = (string) $this->request->project->donorName();

        return new Content(markdown: 'mail.choose-location', with: [
            // Test gifts are saved as "DEMO - name"; the donor sees the name.
            'donor' => trim((string) preg_replace('/^'.preg_quote(TestGift::DONOR_PREFIX, '/').' - /', '', $donor)),
            'charity' => config('wms.agreement.charity'),
            'project' => $this->request->project,
            'url' => route('donor-location.show', $this->request->token),
            'expires' => $this->request->expires_at->format('d M Y'),
        ]);
    }
}

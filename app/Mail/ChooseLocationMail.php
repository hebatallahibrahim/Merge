<?php

declare(strict_types=1);

namespace App\Mail;

use App\Domain\Donation\Support\TestGift;
use App\Domain\Project\Models\LocationRequest;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Asks a partner or office where a well should be built, with a button
 * to choose. Carries nothing about the donor, which partners do not see.
 */
class ChooseLocationMail extends Mailable
{
    public function __construct(public LocationRequest $request) {}

    public function envelope(): Envelope
    {
        $test = TestGift::isTestDonation($this->request->project->donation) ? 'TEST · ' : '';

        return new Envelope(subject: $test.'Choose the location for well '.$this->request->project->project_id);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.choose-location', with: [
            'greeting' => $this->request->implementer ? "Dear {$this->request->implementer->name}," : 'Dear colleague,',
            'charity' => config('wms.agreement.charity'),
            'project' => $this->request->project,
            'url' => route('choose-location.show', $this->request->token),
            'expires' => $this->request->expires_at->format('d M Y'),
        ]);
    }
}

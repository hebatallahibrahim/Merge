<?php

declare(strict_types=1);

namespace App\Domain\Donation\Actions;

use App\Domain\Donation\Models\Donation;
use App\Domain\Donation\Models\DonorCommunication;
use App\Domain\Donation\Support\DonorEmailTemplates;
use App\Mail\DonorMessageMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;

/**
 * Sends Donor Care's email to the donor and records it against the gift
 * (client document, 28 November 2026: "the communication is recorded
 * against the donor/donation for future follow-up").
 *
 * Sent straight away rather than queued: the live server runs no queue
 * worker. Recorded only once the mail server has taken it, so the history
 * never shows an email that did not go.
 */
final readonly class SendDonorEmail
{
    /**
     * @param  array{to: string, subject: string, body: string, template?: ?string, project_id?: ?int, attachments?: list<string>}  $data
     */
    public function handle(Donation $donation, User $by, array $data): DonorCommunication
    {
        if (! filter_var($data['to'], FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException("The donor's email address is not valid.");
        }

        $attachments = array_values($data['attachments'] ?? []);

        Mail::to($data['to'])->send(new DonorMessageMail($donation, $data['subject'], $data['body'], $attachments));

        return DB::transaction(function () use ($donation, $by, $data, $attachments): DonorCommunication {
            $template = $data['template'] ?? null;

            $entry = $donation->communications()->create([
                'project_id' => $data['project_id'] ?? null,
                'kind' => DonorCommunication::EMAIL_SENT,
                'template' => $template,
                'recipient' => $data['to'],
                'subject' => $data['subject'],
                'body' => $data['body'],
                'attachments' => $attachments === [] ? null : $attachments,
                'user_id' => $by->getKey(),
                'occurred_at' => now(),
            ]);

            // The first address used is kept, so the next email finds it.
            $changes = array_filter([
                'communication_status' => DonorEmailTemplates::statusAfter($template),
                'donor_email' => blank($donation->donor_email) ? $data['to'] : null,
            ]);

            if ($changes !== []) {
                $donation->update($changes);
            }

            return $entry;
        });
    }
}

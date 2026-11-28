<?php

declare(strict_types=1);

namespace App\Domain\Donation\Actions;

use App\Domain\Donation\Models\CommunicationStatus;
use App\Domain\Donation\Models\Donation;
use App\Domain\Donation\Models\DonorCommunication;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Adds a follow-up note, an email the donor sent, or an update sent
 * outside the system to the donor's history, and optionally moves where
 * Donor Care stands with the donor.
 */
final readonly class RecordDonorCommunication
{
    /**
     * @param  array{kind: string, body: string, subject?: ?string, project_id?: ?int, occurred_at?: mixed, communication_status?: ?string}  $data
     */
    public function handle(Donation $donation, User $by, array $data): DonorCommunication
    {
        // "Email sent" is only ever written by SendDonorEmail, once it went.
        $kinds = array_diff(array_keys(DonorCommunication::kinds()), [DonorCommunication::EMAIL_SENT]);

        if (! in_array($data['kind'], $kinds, true)) {
            throw new InvalidArgumentException('Choose a note, an email received or an update sent.');
        }

        return DB::transaction(function () use ($donation, $by, $data): DonorCommunication {
            $entry = $donation->communications()->create([
                'project_id' => $data['project_id'] ?? null,
                'kind' => $data['kind'],
                'subject' => $data['subject'] ?? null,
                'body' => $data['body'],
                'user_id' => $by->getKey(),
                'occurred_at' => $data['occurred_at'] ?? now(),
            ]);

            if (filled($data['communication_status'] ?? null)) {
                $donation->update(['communication_status' => CommunicationStatus::from($data['communication_status'])]);
            }

            return $entry;
        });
    }
}

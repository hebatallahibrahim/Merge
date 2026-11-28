<?php

declare(strict_types=1);

namespace App\Domain\Donation\Actions;

use App\Domain\Donation\Exceptions\DonorCommunicationRefused;
use App\Domain\Donation\Models\CommunicationStatus;
use App\Domain\Donation\Models\Donation;
use App\Domain\Donation\Models\DonorCommunication;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Adds a follow-up note, a call or the donor's reply to the communication
 * history (the client's Donor Care workflow, Screen 02, "Add
 * Communication Note"), and can set where the follow-up stands, for
 * example "Follow-up Needed" when Operations asks for a detail.
 */
final readonly class RecordDonorCommunication
{
    public function handle(
        Donation $donation,
        User $user,
        string $kind,
        string $body,
        ?int $projectId = null,
        ?string $subject = null,
        ?CommunicationStatus $status = null,
        ?Carbon $occurredAt = null,
    ): DonorCommunication {
        if (! SendDonorEmail::mayCommunicate($user)) {
            throw DonorCommunicationRefused::notAuthorised();
        }

        if (! array_key_exists($kind, DonorCommunication::MANUAL_KINDS)) {
            throw new InvalidArgumentException("Unknown kind of communication: {$kind}");
        }

        if ($projectId !== null && ! $donation->projects()->whereKey($projectId)->exists()) {
            throw DonorCommunicationRefused::notThisGift();
        }

        return DB::transaction(function () use ($donation, $user, $kind, $body, $projectId, $subject, $status, $occurredAt): DonorCommunication {
            $entry = $donation->communications()->create([
                'project_id' => $projectId,
                'user_id' => $user->getKey(),
                'kind' => $kind,
                'status' => DonorCommunication::STATUS_SENT,
                'subject' => $subject,
                'body' => $body,
                'occurred_at' => $occurredAt ?? now(),
            ]);

            if ($status !== null) {
                $donation->forceFill(['communication_status' => $status])->save();
            }

            return $entry;
        });
    }
}

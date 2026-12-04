<?php

declare(strict_types=1);

namespace App\Domain\Donation\Actions;

use App\Domain\Donation\Exceptions\DonorCommunicationRefused;
use App\Domain\Donation\Models\Donation;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Sets, moves or clears the next time Donor Care means to contact the
 * donor (the client's Donor Care design, Screen 02, "Set Follow-up"). The
 * daily alerts tell Donor Care when it is due.
 */
final readonly class SetDonorFollowUp
{
    public function handle(Donation $donation, User $user, ?Carbon $on, ?string $note = null): Donation
    {
        if (! SendDonorEmail::mayCommunicate($user)) {
            throw DonorCommunicationRefused::notAuthorised();
        }

        $donation->forceFill([
            'next_follow_up_on' => $on?->toDateString(),
            'next_follow_up_note' => $on !== null && filled($note) ? trim($note) : null,
        ])->save();

        return $donation;
    }
}

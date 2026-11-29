<?php

declare(strict_types=1);

namespace App\Domain\Donation\Actions;

use App\Domain\Donation\Exceptions\DonorCommunicationRefused;
use App\Domain\Donation\Models\CommunicationStatus;
use App\Domain\Donation\Models\Donation;
use App\Domain\Donation\Models\DonorCommunication;
use App\Models\User;
use App\Notifications\TeamNotifier;
use Illuminate\Support\Facades\DB;

/**
 * Operations asks Donor Care to get a detail from the donor (the client's
 * Donor Care workflow, 28 November 2026, step 4A: "Operations sends a
 * request when donor information or a restriction is unclear or
 * missing"). The question goes on the gift's communication history, the
 * gift turns Follow-up Needed, and Donor Care is told.
 */
final readonly class AskDonorCare
{
    public function __construct(private TeamNotifier $notifier) {}

    public static function mayAsk(?User $user): bool
    {
        return $user?->role?->managesProjects() ?? false;
    }

    public function handle(Donation $donation, User $user, string $question, ?int $projectId = null): DonorCommunication
    {
        if (! self::mayAsk($user)) {
            throw DonorCommunicationRefused::notAuthorised();
        }

        $project = $projectId === null ? null : $donation->projects()->whereKey($projectId)->first();

        if ($projectId !== null && $project === null) {
            throw DonorCommunicationRefused::notThisGift();
        }

        $entry = DB::transaction(function () use ($donation, $user, $question, $projectId): DonorCommunication {
            $entry = $donation->communications()->create([
                'project_id' => $projectId,
                'user_id' => $user->getKey(),
                'kind' => DonorCommunication::KIND_CLARIFICATION_REQUEST,
                'status' => DonorCommunication::STATUS_SENT,
                'subject' => 'Clarification needed from the donor',
                'body' => trim($question),
                'occurred_at' => now(),
            ]);

            $donation->forceFill(['communication_status' => CommunicationStatus::FollowUpNeeded])->save();

            return $entry;
        });

        $this->notifier->clarificationRequested($donation, $user, trim($question), $project);

        return $entry;
    }
}

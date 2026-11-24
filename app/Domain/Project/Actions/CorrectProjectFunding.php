<?php

declare(strict_types=1);

namespace App\Domain\Project\Actions;

use App\Domain\Payment\Models\ProjectPayment;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\PaymentStatus;
use App\Domain\Project\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Corrects the funds received on a well: a mistyped amount, or money
 * refunded to the donor. Written as its own row with the reason, rather
 * than by editing the original, so the trail shows both; the funds held
 * and the funding status follow it.
 */
final readonly class CorrectProjectFunding
{
    public function handle(Project $project, User $user, float $amount, ?string $reason): Project
    {
        if (! ($user->role?->managesPayments() ?? false)) {
            throw InvalidProjectTransition::notAuthorisedForFinance();
        }

        if ($project->isArchived()) {
            throw InvalidProjectTransition::projectArchived();
        }

        if (! is_finite($amount) || abs($amount) < 0.01 || blank($reason)) {
            throw InvalidProjectTransition::correctionIncomplete();
        }

        $received = round((float) $project->amount_received + $amount, 2);

        if ($received < 0) {
            throw InvalidProjectTransition::correctionBelowZero();
        }

        DB::transaction(function () use ($project, $user, $amount, $reason, $received) {
            ProjectPayment::create([
                'project_id' => $project->getKey(),
                'direction' => ProjectPayment::DIRECTION_IN,
                'amount' => round($amount, 2),
                'currency' => $project->currency,
                'occurred_at' => today(),
                'note' => 'Correction: '.trim($reason),
                'recorded_by' => $user->getKey(),
            ]);

            $project->forceFill([
                'amount_received' => $received,
                'payment_status' => PaymentStatus::fromRatio(
                    $received,
                    $project->contracted_amount !== null ? (float) $project->contracted_amount : null,
                )->value,
            ])->save();
        });

        return $project->refresh();
    }
}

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
 * Adjusts the funds received on a well, with an audit trail (client,
 * 4 December 2026: "Adjust Funds Received (With Audit Trail)").
 *
 * Two kinds, told apart on the row:
 * - a Correction fixes a recording error, adding or taking away;
 * - a Refund is money returned to the donor, a financial movement of its
 *   own, always taken off.
 *
 * Each is its own row with the reason, the date and who made it, rather
 * than an edit of the original, so the first entry and every adjustment
 * stay on record. The funds held and the funding status follow it.
 */
final readonly class CorrectProjectFunding
{
    public function handle(
        Project $project,
        User $user,
        float $amount,
        ?string $reason,
        string $type = ProjectPayment::ADJUSTMENT_CORRECTION,
    ): Project {
        if (! ($user->role?->managesPayments() ?? false)) {
            throw InvalidProjectTransition::notAuthorisedForFinance();
        }

        if ($project->isArchived()) {
            throw InvalidProjectTransition::projectArchived();
        }

        if (! array_key_exists($type, ProjectPayment::ADJUSTMENT_TYPES)
            || ! is_finite($amount) || abs($amount) < 0.01 || blank($reason)) {
            throw InvalidProjectTransition::adjustmentIncomplete();
        }

        // A refund always takes money off, whichever sign was typed.
        if ($type === ProjectPayment::ADJUSTMENT_REFUND) {
            $amount = -abs($amount);
        }

        $received = round((float) $project->amount_received + $amount, 2);

        if ($received < 0) {
            throw InvalidProjectTransition::correctionBelowZero();
        }

        DB::transaction(function () use ($project, $user, $amount, $reason, $received, $type) {
            ProjectPayment::create([
                'project_id' => $project->getKey(),
                'direction' => ProjectPayment::DIRECTION_IN,
                'adjustment_type' => $type,
                'amount' => round($amount, 2),
                'currency' => $project->currency,
                'occurred_at' => today(),
                'note' => ProjectPayment::ADJUSTMENT_TYPES[$type].': '.trim((string) $reason),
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

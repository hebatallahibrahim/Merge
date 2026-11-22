<?php

declare(strict_types=1);

namespace App\Domain\Project\Actions;

use App\Domain\Payment\Models\ProjectPayment;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\PaymentStatus;
use App\Domain\Project\Models\Project;
use App\Notifications\TeamNotifier;
use Illuminate\Support\Facades\DB;

/**
 * Records money collected toward a project and recalculates its funding
 * status.
 *
 * This is how recurring gifts accumulate: each monthly payment adds to
 * the total, and once the threshold is crossed the project becomes ready
 * for execution. The operational stage is untouched — funding and
 * progress are separate axes.
 */
final class RecordProjectFunding
{
    public function __construct(private readonly TeamNotifier $notifier) {}

    public function handle(
        Project $project,
        float $amount,
        ?int $donationId = null,
        ?string $note = null,
    ): Project {
        // The form already refuses these, but the action is also called
        // from imports and code: a negative "payment" would quietly cut
        // the funds held and could drop a project out of execution.
        if (! is_finite($amount) || $amount <= 0) {
            throw InvalidProjectTransition::fundingMustBePositive();
        }

        $couldExecute = $project->payment_status->allowsExecution();

        DB::transaction(function () use ($project, $amount, $donationId, $note) {
            ProjectPayment::create([
                'project_id' => $project->getKey(),
                'donation_id' => $donationId,
                'direction' => ProjectPayment::DIRECTION_IN,
                'amount' => $amount,
                'currency' => $project->currency,
                'occurred_at' => now(),
                'note' => $note,
                'recorded_by' => auth()->id(),
            ]);

            // Added to what is already held, not rebuilt from payment rows:
            // a project made from a gift starts with the gift's share in
            // amount_received and no payment row for it, so a sum of rows
            // would forget the gift and drop a funded project below 70%.
            $received = (float) $project->amount_received + $amount;

            $project->forceFill([
                'amount_received' => $received,
                'payment_status' => PaymentStatus::fromRatio(
                    $received,
                    $project->contracted_amount !== null
                        ? (float) $project->contracted_amount
                        : null,
                )->value,
            ])->save();
        });

        $project->refresh();

        // Only the payment that crosses the threshold is news.
        if (! $couldExecute && $project->payment_status->allowsExecution()) {
            $this->notifier->fundedForExecution($project);
        }

        return $project;
    }
}

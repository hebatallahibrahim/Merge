<?php

declare(strict_types=1);

namespace App\Domain\Payment\Actions;

use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\Project;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Sets the well's approved budget, its admin fee and the donor's
 * restriction, signed by Finance (the workbook's "funding / budget
 * allocation: Finance, authorised financial approver").
 *
 * The admin fee is given as an amount or as a rate of the gift (client,
 * 4 December 2026); given as a rate, the amount is worked out from the
 * gift. The approved budget is entered on its own and is never set from
 * the gift less the fee: the two are different figures, and the Budget
 * screen shows the difference between them.
 *
 * Approved By is whoever signs; the approval date is theirs to give (the
 * day it was approved), not later than today.
 *
 * Who may approve above which amount is not set by the client yet; until
 * then anyone in Finance (or an Administrator) approves any amount.
 */
final readonly class ApproveProjectBudget
{
    public function handle(
        Project $project,
        User $user,
        float $budget,
        ?float $adminFee = null,
        ?string $restriction = null,
        ?float $adminFeeRate = null,
        ?CarbonInterface $approvedOn = null,
    ): Project {
        if (! ($user->role?->managesPayments() ?? false)) {
            throw InvalidProjectTransition::notAuthorisedForFinance();
        }

        if ($project->isArchived()) {
            throw InvalidProjectTransition::projectArchived();
        }

        if (! is_finite($budget) || $budget <= 0 || ($adminFee !== null && $adminFee < 0)
            || ($adminFeeRate !== null && ($adminFeeRate < 0 || $adminFeeRate > 100))) {
            throw InvalidProjectTransition::fundingMustBePositive();
        }

        if ($approvedOn !== null && $approvedOn->isAfter(today())) {
            throw InvalidProjectTransition::approvalDateInFuture();
        }

        $gift = $project->donation?->amountPerProject();

        if ($adminFeeRate !== null && $adminFee === null && $gift !== null) {
            $adminFee = $gift * $adminFeeRate / 100;
        }

        $project->forceFill([
            'approved_budget' => round($budget, 2),
            'admin_fee' => $adminFee !== null ? round($adminFee, 2) : null,
            'admin_fee_rate' => $adminFeeRate !== null ? round($adminFeeRate, 2) : null,
            'donor_restriction' => filled($restriction) ? trim($restriction) : null,
            'budget_approved_by' => $user->getKey(),
            'budget_approved_at' => $approvedOn !== null ? $approvedOn->copy()->startOfDay() : now(),
        ])->save();

        return $project;
    }
}

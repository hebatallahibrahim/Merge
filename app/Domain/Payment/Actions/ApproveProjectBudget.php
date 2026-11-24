<?php

declare(strict_types=1);

namespace App\Domain\Payment\Actions;

use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\Project;
use App\Models\User;

/**
 * Sets the well's approved budget, its admin fee and the donor's
 * restriction, signed by Finance (the workbook's "funding / budget
 * allocation: Finance, authorised financial approver").
 *
 * Who may approve above which amount is not set by the client yet; until
 * then anyone in Finance (or an Administrator) approves any amount.
 */
final readonly class ApproveProjectBudget
{
    public function handle(Project $project, User $user, float $budget, ?float $adminFee = null, ?string $restriction = null): Project
    {
        if (! ($user->role?->managesPayments() ?? false)) {
            throw InvalidProjectTransition::notAuthorisedForFinance();
        }

        if ($project->isArchived()) {
            throw InvalidProjectTransition::projectArchived();
        }

        if (! is_finite($budget) || $budget <= 0 || ($adminFee !== null && $adminFee < 0)) {
            throw InvalidProjectTransition::fundingMustBePositive();
        }

        $project->forceFill([
            'approved_budget' => round($budget, 2),
            'admin_fee' => $adminFee !== null ? round($adminFee, 2) : null,
            'donor_restriction' => filled($restriction) ? trim($restriction) : null,
            'budget_approved_by' => $user->getKey(),
            'budget_approved_at' => now(),
        ])->save();

        return $project;
    }
}

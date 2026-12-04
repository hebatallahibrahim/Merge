<?php

declare(strict_types=1);

namespace App\Domain\Payment\Actions;

use App\Domain\Payment\Models\FinancialReconciliation;
use App\Domain\Payment\Support\ReconciliationStatus;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\Project;
use App\Models\User;

/**
 * A second person in Finance (or an Administrator) approves the submitted
 * reconciliation, which closes it: Reconciled and Closed. Never the person
 * who prepared it (client, 4 December 2026).
 */
final readonly class ApproveReconciliation
{
    public function handle(Project $project, User $user): FinancialReconciliation
    {
        if (! ($user->role?->managesPayments() ?? false)) {
            throw InvalidProjectTransition::notAuthorisedForFinance();
        }

        $reconciliation = $project->reconciliations()->first();

        if ($reconciliation?->status !== ReconciliationStatus::PendingApproval) {
            throw InvalidProjectTransition::reconciliationNotAt('pending approval');
        }

        if ((int) $reconciliation->reconciled_by === (int) $user->getKey()) {
            throw InvalidProjectTransition::reconciliationNeedsSecondPerson();
        }

        $reconciliation->update([
            'status' => ReconciliationStatus::Reconciled,
            'approved_by' => $user->getKey(),
            'approved_at' => now(),
        ]);

        return $reconciliation;
    }
}

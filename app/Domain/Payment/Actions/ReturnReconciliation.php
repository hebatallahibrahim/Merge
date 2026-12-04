<?php

declare(strict_types=1);

namespace App\Domain\Payment\Actions;

use App\Domain\Payment\Models\FinancialReconciliation;
use App\Domain\Payment\Support\ReconciliationStatus;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\Project;
use App\Models\User;

/**
 * The approver sends a submitted reconciliation back to In Progress with
 * the reason, kept in its notes with the name and date, so the trail shows
 * why it went back.
 */
final readonly class ReturnReconciliation
{
    public function handle(Project $project, User $user, string $reason): FinancialReconciliation
    {
        if (! ($user->role?->managesPayments() ?? false)) {
            throw InvalidProjectTransition::notAuthorisedForFinance();
        }

        if (blank($reason)) {
            throw InvalidProjectTransition::returnReasonRequired();
        }

        $reconciliation = $project->reconciliations()->first();

        if ($reconciliation?->status !== ReconciliationStatus::PendingApproval) {
            throw InvalidProjectTransition::reconciliationNotAt('pending approval');
        }

        $line = 'Returned by '.$user->name.' on '.now()->format('d M Y').': '.trim($reason);

        $reconciliation->update([
            'status' => ReconciliationStatus::InProgress,
            'submitted_at' => null,
            'explanation' => trim(($reconciliation->explanation ?? '')."\n\n".$line),
        ]);

        return $reconciliation;
    }
}

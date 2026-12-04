<?php

declare(strict_types=1);

namespace App\Domain\Payment\Actions;

use App\Domain\Payment\Models\FinancialReconciliation;
use App\Domain\Payment\Support\ProjectFinances;
use App\Domain\Payment\Support\ReconciliationStatus;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\Project;
use App\Models\User;

/**
 * Finance submits the reconciliation for approval. The figures are frozen
 * as they stand now. Where they do not balance, or spending is beyond the
 * budget by more than the threshold, the notes must say why.
 */
final readonly class SubmitReconciliation
{
    public function handle(Project $project, User $user, ?string $notes = null): FinancialReconciliation
    {
        if (! ($user->role?->managesPayments() ?? false)) {
            throw InvalidProjectTransition::notAuthorisedForFinance();
        }

        if ($project->isArchived()) {
            throw InvalidProjectTransition::projectArchived();
        }

        $reconciliation = $project->reconciliations()->first();

        if ($reconciliation?->status !== ReconciliationStatus::InProgress) {
            throw InvalidProjectTransition::reconciliationNotAt('in progress');
        }

        $figures = ProjectFinances::of($project);
        $notes = filled($notes) ? trim($notes) : null;

        if (ProjectFinances::needsExplanation($figures) && $notes === null) {
            throw InvalidProjectTransition::reconciliationNeedsExplanation();
        }

        $reconciliation->update([
            'status' => ReconciliationStatus::PendingApproval,
            'figures' => $figures,
            'explanation' => $notes,
            'reconciled_by' => $user->getKey(),
            'reconciled_at' => now(),
            'submitted_at' => now(),
        ]);

        return $reconciliation;
    }
}

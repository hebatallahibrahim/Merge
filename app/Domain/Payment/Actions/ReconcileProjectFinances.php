<?php

declare(strict_types=1);

namespace App\Domain\Payment\Actions;

use App\Domain\Payment\Models\FinancialReconciliation;
use App\Domain\Payment\Support\ProjectFinances;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\Project;
use App\Models\User;

/**
 * Finance's final reconciliation of a well (the workbook's "Water Well
 * Final Financial Reconciliation: complete the final reconciliation and
 * verify supporting evidence").
 *
 * The figures are frozen as they stand. Where they do not balance, or
 * spending is beyond the budget by more than the threshold, Finance says
 * why before signing. A newer reconciliation replaces an older one as
 * the current record; the older stays as history.
 */
final readonly class ReconcileProjectFinances
{
    public function handle(Project $project, User $user, ?string $explanation = null): FinancialReconciliation
    {
        if (! ($user->role?->managesPayments() ?? false)) {
            throw InvalidProjectTransition::notAuthorisedForFinance();
        }

        if ($project->isArchived()) {
            throw InvalidProjectTransition::projectArchived();
        }

        $figures = ProjectFinances::of($project);
        $explanation = filled($explanation) ? trim($explanation) : null;

        if (ProjectFinances::needsExplanation($figures) && $explanation === null) {
            throw InvalidProjectTransition::reconciliationNeedsExplanation();
        }

        return $project->reconciliations()->create([
            'figures' => $figures,
            'explanation' => $explanation,
            'reconciled_by' => $user->getKey(),
            'reconciled_at' => now(),
        ]);
    }
}

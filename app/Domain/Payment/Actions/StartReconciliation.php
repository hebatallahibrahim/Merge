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
 * Finance starts the well's final reconciliation (the workbook's "Water
 * Well Final Financial Reconciliation"): Pending Reconciliation becomes
 * Reconciliation In Progress. The figures are taken now and again when it
 * is submitted. A reconciliation already approved can be done again; the
 * older one stays as history.
 */
final readonly class StartReconciliation
{
    public function handle(Project $project, User $user, ?string $notes = null): FinancialReconciliation
    {
        if (! ($user->role?->managesPayments() ?? false)) {
            throw InvalidProjectTransition::notAuthorisedForFinance();
        }

        if ($project->isArchived()) {
            throw InvalidProjectTransition::projectArchived();
        }

        if ($project->reconciliationStatus()->isOpen()) {
            throw InvalidProjectTransition::reconciliationAlreadyOpen();
        }

        return $project->reconciliations()->create([
            'status' => ReconciliationStatus::InProgress,
            'figures' => ProjectFinances::of($project),
            'explanation' => filled($notes) ? trim($notes) : null,
            'reconciled_by' => $user->getKey(),
            'reconciled_at' => now(),
        ]);
    }
}

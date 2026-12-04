<?php

declare(strict_types=1);

namespace App\Domain\Payment\Support;

/**
 * Where a well's final financial reconciliation stands (client, 4 December
 * 2026). Finance prepares it, submits it, and a second person in Finance
 * (or an Administrator) approves it, which closes it.
 */
enum ReconciliationStatus: string
{
    /** Nothing started yet; there is no row for this one. */
    case Pending = 'pending';
    case InProgress = 'in_progress';
    case PendingApproval = 'pending_approval';
    case Reconciled = 'reconciled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending Reconciliation',
            self::InProgress => 'Reconciliation In Progress',
            self::PendingApproval => 'Pending Approval',
            self::Reconciled => 'Reconciled and Closed',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'gray',
            self::InProgress => 'info',
            self::PendingApproval => 'warning',
            self::Reconciled => 'success',
        };
    }

    /** Still being worked on: a new one is not started beside it. */
    public function isOpen(): bool
    {
        return in_array($this, [self::InProgress, self::PendingApproval], true);
    }
}

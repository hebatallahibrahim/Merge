<?php

declare(strict_types=1);

namespace App\Domain\Implementer\Actions;

use App\Domain\Implementer\Models\ImplementerAgreement;
use App\Notifications\TeamNotifier;

/**
 * Tells the team about agreements that end within two months.
 *
 * The client asked for the warning months ahead because renewing an MoU
 * takes time, and a lapsed agreement silently stops its rates applying
 * to new contracts. Each agreement is announced once per end date;
 * moving the end date (a renewal) clears the mark.
 *
 * Run daily by the scheduler (wms:agreement-renewals).
 */
final readonly class WarnOfExpiringAgreements
{
    public function __construct(private TeamNotifier $notifier) {}

    /** @return int How many agreements were announced. */
    public function handle(): int
    {
        $due = ImplementerAgreement::query()
            ->with('implementer')
            ->whereNull('renewal_notified_at')
            ->whereDate('valid_to', '>=', today())
            ->whereDate('valid_to', '<=', today()->addMonthsNoOverflow(ImplementerAgreement::RENEWAL_NOTICE_MONTHS))
            ->get();

        foreach ($due as $agreement) {
            $this->notifier->agreementNeedsRenewal($agreement);
            $agreement->forceFill(['renewal_notified_at' => now()])->saveQuietly();
        }

        return $due->count();
    }
}

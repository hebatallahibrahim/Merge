<?php

declare(strict_types=1);

namespace App\Domain\Contract\Actions;

use App\Domain\Contract\Exceptions\AgreementRefused;
use App\Domain\Contract\Models\Contract;
use App\Enums\PartnerPermission;
use App\Models\User;
use App\Notifications\TeamNotifier;

/**
 * The partner accepts a well's agreement online (6 November 2026).
 *
 * Kept as given: the login that accepted, the name typed in, the time
 * and the address it came from. That record stands in for a signature,
 * and the printed agreement shows it.
 */
final readonly class AcceptAgreement
{
    public function __construct(private TeamNotifier $notifier) {}

    public function handle(Contract $contract, User $user, string $typedName, ?string $ip = null): Contract
    {
        if (! $user->isPartner() || $user->implementer_id === null || $user->implementer_id !== $contract->implementer_id
            || ! $user->hasPartnerPermission(PartnerPermission::AcceptAgreement)) {
            throw AgreementRefused::notThePartner();
        }

        if ($contract->isAccepted()) {
            throw AgreementRefused::alreadyAccepted($contract->accepted_at->format('d M Y'));
        }

        if (($missing = $contract->missingTerms()) !== []) {
            throw AgreementRefused::incomplete($missing);
        }

        if (blank($typedName)) {
            throw AgreementRefused::nameRequired();
        }

        $contract->forceFill([
            'accepted_at' => now(),
            'accepted_by' => $user->getKey(),
            'accepted_name' => trim($typedName),
            'accepted_ip' => $ip,
        ])->save();

        $this->notifier->agreementAccepted($contract);

        return $contract;
    }
}

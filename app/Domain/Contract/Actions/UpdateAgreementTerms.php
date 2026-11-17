<?php

declare(strict_types=1);

namespace App\Domain\Contract\Actions;

use App\Domain\Contract\Models\Contract;
use App\Domain\Project\Models\PaymentStatus;
use App\Notifications\TeamNotifier;
use Illuminate\Support\Facades\DB;

/**
 * Sets a well's agreement terms: specifications, price and term.
 *
 * Terms the partner already accepted are not quietly rewritten under
 * it. Changing any of them withdraws the acceptance, and the partner is
 * asked to accept the new terms.
 */
final readonly class UpdateAgreementTerms
{
    /** What the partner accepts. A change to any of these needs accepting again. */
    private const TERMS = ['project_title', 'specifications', 'plaque_details', 'starts_on', 'ends_on', 'contracted_price'];

    public function __construct(private TeamNotifier $notifier) {}

    /** @param  array<string, mixed>  $terms */
    public function handle(Contract $contract, array $terms): Contract
    {
        $wasAccepted = $contract->isAccepted();

        DB::transaction(function () use ($contract, $terms) {
            $contract->fill(array_intersect_key($terms, array_flip(self::TERMS)));

            if (! $contract->isDirty(self::TERMS)) {
                return;
            }

            if ($contract->isDirty('ends_on')) {
                $contract->expected_delivery = $contract->ends_on;
            }

            if ($contract->isAccepted()) {
                $contract->forceFill([
                    'accepted_at' => null,
                    'accepted_by' => null,
                    'accepted_name' => null,
                    'accepted_ip' => null,
                ]);
            }

            $priceChanged = $contract->isDirty('contracted_price');
            $contract->save();

            // Funding is measured against the contract, as at signing.
            if ($priceChanged) {
                $project = $contract->project;
                $project->forceFill([
                    'contracted_amount' => $contract->contracted_price,
                    'payment_status' => PaymentStatus::fromRatio(
                        (float) $project->amount_received,
                        (float) $contract->contracted_price,
                    ),
                ])->save();
            }
        });

        // The partner hears once there is something it can accept.
        if ($contract->wasChanged(self::TERMS) && ! $contract->isAccepted() && $contract->missingTerms() === []) {
            $this->notifier->agreementReady($contract, reaccept: $wasAccepted);
        }

        return $contract;
    }
}

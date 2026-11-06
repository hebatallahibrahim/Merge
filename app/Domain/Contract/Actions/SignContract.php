<?php

declare(strict_types=1);

namespace App\Domain\Contract\Actions;

use App\Domain\Contract\Models\Contract;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\PaymentStatus;
use App\Domain\Project\Models\Project;
use App\Domain\Project\States\Contracted;
use App\Domain\Project\States\CountryAssigned;
use App\Domain\Project\States\ImplementerAssigned;
use App\Domain\Project\Support\ProjectTransitioner;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Agrees terms with a partner and fixes the price.
 *
 * The rate in force is read once, here, and copied onto the contract.
 * Nothing reads the live rate afterwards, so a mid-year adjustment can
 * never rewrite the value of a project already contracted.
 *
 * Choosing the partner and signing happen in one sitting in practice,
 * so one button does both. The project still passes through
 * Implementer Assigned on the way, so the history (and the donor's
 * status in the CRM) shows the partner being chosen before the contract.
 */
final readonly class SignContract
{
    public function __construct(private ProjectTransitioner $transitioner) {}

    public function handle(
        Project $project,
        Implementer $implementer,
        ?string $specifications = null,
        ?string $projectTitle = null,
        ?string $plaqueDetails = null,
        ?string $expectedDelivery = null,
        ?float $overridePrice = null,
        ?string $startsOn = null,
        ?string $endsOn = null,
    ): Contract {
        if (! $project->hasLocation()) {
            throw InvalidProjectTransition::locationRequired();
        }

        // An inactive partner is one the charity has stopped working with;
        // its country registrations may still read active.
        if (! $implementer->is_active) {
            throw InvalidProjectTransition::implementerInactive($implementer->name);
        }

        if (! $implementer->worksIn($project->country)) {
            throw InvalidProjectTransition::notActiveInCountry($implementer->name, $project->country->name);
        }

        $price = $implementer->currentPriceFor(
            wellType: $project->wellType,
            country: $project->country,
            region: $project->region,
        );

        $amount = $overridePrice ?? ($price?->price !== null ? (float) $price->price : null);

        // Without a well type there is no rate to look up. A typed-in
        // price is still a valid contract, so only its absence is refused.
        if ($amount === null && $project->wellType === null) {
            throw InvalidProjectTransition::wellTypeRequired();
        }

        if ($amount === null) {
            throw InvalidProjectTransition::noPriceAgreement(
                $implementer->name,
                $project->wellType?->name ?? 'this project type',
            );
        }

        $contract = null;

        // Both moves or neither: a partner recorded without a contract
        // would leave the project stranded half way.
        DB::transaction(function () use (
            $project, $implementer, $price, $amount, $specifications,
            $projectTitle, $plaqueDetails, $expectedDelivery, $startsOn, $endsOn, &$contract
        ) {
            if ($project->status instanceof CountryAssigned) {
                $this->transitioner->transition(
                    project: $project,
                    target: ImplementerAssigned::class,
                    note: "Partner chosen: {$implementer->name}",
                    sideEffects: fn (Project $project) => $project->forceFill([
                        'implementer_id' => $implementer->getKey(),
                        'implementer_assigned_by' => Auth::id(),
                        'implementer_assigned_at' => now(),
                    ])->save(),
                );
            }

            $this->transitioner->transition(
                project: $project,
                target: Contracted::class,
                note: $projectTitle,
                sideEffects: function (Project $project) use (
                    $implementer, $price, $amount, $specifications,
                    $projectTitle, $plaqueDetails, $expectedDelivery, $startsOn, $endsOn, &$contract
                ) {
                    $contract = Contract::create([
                        'reference' => $this->nextReference(),
                        'project_id' => $project->getKey(),
                        'implementer_id' => $implementer->getKey(),
                        'contracted_price' => $amount,
                        'currency' => $price->currency ?? $project->currency,
                        'source_price_id' => $price?->getKey(),
                        'specifications' => $specifications,
                        'project_title' => $projectTitle,
                        'plaque_details' => $plaqueDetails,
                        'expected_delivery' => $expectedDelivery ?? $endsOn,
                        'starts_on' => $startsOn,
                        'ends_on' => $endsOn,
                        'signed_at' => now(),
                        'signed_by' => Auth::id(),
                    ]);

                    // Funding is measured against the contract, so the
                    // status means nothing until there is one. Recalculate
                    // now that there is, or a fully paid gift still reads
                    // "Not funded" and execution is refused.
                    $project->forceFill([
                        'implementer_id' => $implementer->getKey(),
                        'implementer_assigned_by' => $project->implementer_assigned_by ?? Auth::id(),
                        'implementer_assigned_at' => $project->implementer_assigned_at ?? now(),
                        'contracted_amount' => $amount,
                        'payment_status' => PaymentStatus::fromRatio(
                            (float) $project->amount_received,
                            $amount,
                        ),
                    ])->save();
                },
            );
        });

        return $contract;
    }

    /**
     * One running number per year. Continues after the highest number
     * held rather than counting rows: once a contract is removed (test
     * gifts are) the count lands on a reference already taken and the
     * unique index refuses the next contract. Runs inside the signing
     * transaction, so the lock holds until the new contract is written.
     */
    private function nextReference(): string
    {
        $prefix = sprintf('CON-%d-', now()->year);
        $pattern = '/^'.preg_quote($prefix, '/').'(\d{5})$/';

        $last = Contract::where('reference', 'like', $prefix.'%')
            ->lockForUpdate()
            ->pluck('reference')
            ->map(fn (string $reference): int => preg_match($pattern, $reference, $m) === 1 ? (int) $m[1] : 0)
            ->max() ?? 0;

        return sprintf('%s%05d', $prefix, $last + 1);
    }
}

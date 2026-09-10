<?php

declare(strict_types=1);

namespace App\Domain\Contract\Actions;

use App\Domain\Contract\Models\Contract;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\Project;
use App\Domain\Project\States\Contracted;
use App\Domain\Project\Support\ProjectTransitioner;
use Illuminate\Support\Facades\Auth;

/**
 * Agrees terms with a partner and fixes the price.
 *
 * The rate in force is read once, here, and copied onto the contract.
 * Nothing reads the live rate afterwards, so a mid-year adjustment can
 * never rewrite the value of a project already contracted.
 */
final readonly class SignContract
{
    public function __construct(private ProjectTransitioner $transitioner)
    {
    }

    public function handle(
        Project $project,
        Implementer $implementer,
        ?string $specifications = null,
        ?string $projectTitle = null,
        ?string $plaqueDetails = null,
        ?string $expectedDelivery = null,
        ?float $overridePrice = null,
    ): Contract {
        if (! $project->hasLocation()) {
            throw InvalidProjectTransition::locationRequired();
        }

        $price = $implementer->currentPriceFor(
            wellType: $project->wellType,
            country: $project->country,
            region: $project->region,
        );

        $amount = $overridePrice ?? ($price?->price !== null ? (float) $price->price : null);

        if ($amount === null) {
            throw InvalidProjectTransition::noPriceAgreement(
                $implementer->name,
                $project->wellType?->name ?? 'this project type',
            );
        }

        $contract = null;

        $this->transitioner->transition(
            project: $project,
            target: Contracted::class,
            note: $projectTitle,
            sideEffects: function (Project $project) use (
                $implementer, $price, $amount, $specifications,
                $projectTitle, $plaqueDetails, $expectedDelivery, &$contract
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
                    'expected_delivery' => $expectedDelivery,
                    'signed_at' => now(),
                    'signed_by' => Auth::id(),
                ]);

                $project->forceFill([
                    'implementer_id' => $implementer->getKey(),
                    'implementer_assigned_by' => Auth::id(),
                    'implementer_assigned_at' => now(),
                    'contracted_amount' => $amount,
                ])->save();
            },
        );

        return $contract;
    }

    private function nextReference(): string
    {
        $year = now()->year;
        $count = Contract::whereYear('signed_at', $year)->count() + 1;

        return sprintf('CON-%d-%05d', $year, $count);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Project\States;

use Spatie\ModelStates\State;
use Spatie\ModelStates\StateConfig;

/**
 * Operational stages only.
 *
 * The client's own document asks for payment status to be held apart
 * from the project stage, so installments do not appear here. Funding
 * gates execution through Project::payment_status instead, which lets a
 * project be "drilling" and "70% funded" at once without the two
 * meanings colliding.
 */
abstract class ProjectState extends State
{
    public static function config(): StateConfig
    {
        return parent::config()
            ->default(DonationReceived::class)

            ->allowTransition(DonationReceived::class, CountryAssigned::class)
            ->allowTransition(CountryAssigned::class, ImplementerAssigned::class)
            ->allowTransition(ImplementerAssigned::class, Contracted::class)
            ->allowTransition(Contracted::class, Drilling::class)
            ->allowTransition(Drilling::class, Construction::class)
            ->allowTransition(Construction::class, Inauguration::class)
            ->allowTransition(Inauguration::class, Closed::class)

            // A stage can fail its report and be sent back.
            ->allowTransition(Construction::class, Drilling::class)
            ->allowTransition(Inauguration::class, Construction::class)

            ->allowTransition(DonationReceived::class, Cancelled::class)
            ->allowTransition(CountryAssigned::class, Cancelled::class)
            ->allowTransition(ImplementerAssigned::class, Cancelled::class)
            ->allowTransition(Contracted::class, Cancelled::class)
            ->allowTransition(Drilling::class, Cancelled::class)
            ->allowTransition(Construction::class, Cancelled::class)
            ->allowTransition(Inauguration::class, Cancelled::class);
    }

    abstract public function label(): string;

    abstract public function color(): string;

    /** The wording sent to Virtuous as Well Status. */
    public function crmLabel(): string
    {
        return $this->label();
    }

    public function isTerminal(): bool
    {
        return false;
    }

    /** Execution stages need funding in place first. */
    public function requiresFunding(): bool
    {
        return false;
    }

    public function isReportableToVirtuous(): bool
    {
        return true;
    }
}

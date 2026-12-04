<?php

declare(strict_types=1);

namespace App\Domain\Project\Models;

/**
 * Funding progress, deliberately separate from the operational stage.
 *
 * A project can be drilling and 70% funded at the same time; conflating
 * the two is what the client's document specifically warns against.
 */
enum PaymentStatus: string
{
    case NotFunded = 'not_funded';
    case PartiallyFunded = 'partially_funded';
    case ReadyForExecution = 'ready_for_execution';   // 70% threshold met
    case FullyFunded = 'fully_funded';

    public function label(): string
    {
        return match ($this) {
            self::NotFunded => 'Not Funded',
            self::PartiallyFunded => 'Partially Funded',
            self::ReadyForExecution => round(self::threshold() * 100).'% Funded',
            // Set on its own once the funds received reach the contract price.
            self::FullyFunded => 'Fully Funded',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::NotFunded => 'gray',
            self::PartiallyFunded => 'warning',
            self::ReadyForExecution => 'info',
            self::FullyFunded => 'success',
        };
    }

    public function allowsExecution(): bool
    {
        return in_array($this, [self::ReadyForExecution, self::FullyFunded], true);
    }

    /**
     * The share of the contract value that must be collected before
     * execution may begin.
     *
     * Read from config so the figure and its basis sit in one place.
     * Whether it is measured gross or net of fees is still open; see
     * config/wms.php.
     */
    public static function threshold(): float
    {
        return (float) config('wms.execution_threshold', 0.70);
    }

    public static function fromRatio(?float $received, ?float $contracted): self
    {
        if ($contracted === null || $contracted <= 0 || $received === null || $received <= 0) {
            return self::NotFunded;
        }

        // Compared in whole cents: as a float, 717.43 / 1024.90 comes out
        // a hair under 0.7, so a project funded to exactly 70% of an odd
        // contract was refused execution.
        $receivedCents = (int) round($received * 100);
        $contractedCents = (int) round($contracted * 100);
        $thresholdCents = (int) round($contractedCents * self::threshold());

        return match (true) {
            $receivedCents >= $contractedCents => self::FullyFunded,
            $receivedCents >= $thresholdCents => self::ReadyForExecution,
            default => self::PartiallyFunded,
        };
    }
}

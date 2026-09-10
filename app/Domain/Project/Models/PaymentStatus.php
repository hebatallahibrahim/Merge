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
            self::NotFunded => 'Not funded',
            self::PartiallyFunded => 'Partially funded',
            self::ReadyForExecution => round(self::threshold() * 100).'% funded — ready for execution',
            self::FullyFunded => '100% funded',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::NotFunded => 'danger',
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

        $ratio = $received / $contracted;

        return match (true) {
            $ratio >= 1.0 => self::FullyFunded,
            $ratio >= self::threshold() => self::ReadyForExecution,
            default => self::PartiallyFunded,
        };
    }
}

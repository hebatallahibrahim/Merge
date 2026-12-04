<?php

declare(strict_types=1);

namespace App\Domain\Lifecycle\Support;

/**
 * Where one step of a well's lifecycle stands. The first five are the
 * client's (Unified Program Lifecycle Structure, 1 December 2026); the
 * last two keep the record honest:
 *
 * - Not applicable: the step does not apply to this well (an engineering
 *   stage marked Not applicable, or a step held for phase two).
 * - Not recorded: the well went past the step before the system tracked
 *   it (for example the 692 wells brought in from earlier records). It is
 *   shown as such rather than claimed as done.
 */
enum StepStatus: string
{
    case Pending = 'pending';
    case InProgress = 'in_progress';
    case OnHold = 'on_hold';
    case Returned = 'returned';
    case Completed = 'completed';
    case NotApplicable = 'not_applicable';
    case NotRecorded = 'not_recorded';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::InProgress => 'In Progress',
            self::OnHold => 'On Hold',
            self::Returned => 'Returned',
            self::Completed => 'Completed',
            self::NotApplicable => 'Not Applicable',
            self::NotRecorded => 'Not Recorded',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'gray',
            self::InProgress => 'info',
            self::OnHold => 'danger',
            self::Returned => 'warning',
            self::Completed => 'success',
            self::NotApplicable, self::NotRecorded => 'gray',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Pending => 'heroicon-o-minus-circle',
            self::InProgress => 'heroicon-o-arrow-path',
            self::OnHold => 'heroicon-o-pause-circle',
            self::Returned => 'heroicon-o-arrow-uturn-left',
            self::Completed => 'heroicon-o-check-circle',
            self::NotApplicable => 'heroicon-o-no-symbol',
            self::NotRecorded => 'heroicon-o-question-mark-circle',
        };
    }

    /** Done with, so the well moves on past it. */
    public function isSettled(): bool
    {
        return in_array($this, [self::Completed, self::NotApplicable, self::NotRecorded], true);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s): array => [$s->value => $s->label()])->all();
    }
}

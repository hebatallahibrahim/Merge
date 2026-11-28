<?php

declare(strict_types=1);

namespace App\Domain\Donation\Models;

/**
 * Where Donor Care stands with the donor of a gift (client document,
 * 28 November 2026). Empty until Donor Care first acts on it.
 */
enum CommunicationStatus: string
{
    case FollowUpNeeded = 'follow_up_needed';
    case LocationUpdateSent = 'location_update_sent';
    case CompletionSent = 'completion_sent';

    public function label(): string
    {
        return match ($this) {
            self::FollowUpNeeded => 'Follow-up needed',
            self::LocationUpdateSent => 'Location update sent',
            self::CompletionSent => 'Completion sent',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::FollowUpNeeded => 'warning',
            self::LocationUpdateSent => 'info',
            self::CompletionSent => 'success',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s): array => [$s->value => $s->label()])->all();
    }
}

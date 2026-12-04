<?php

declare(strict_types=1);

namespace App\Domain\Donation\Models;

/**
 * Where Donor Care's follow-up with a donor stands (the client's Donor
 * Care workflow, 28 November 2026, "Proposed Communication Status").
 * Sending a template email sets it; a note can set it by hand.
 */
enum CommunicationStatus: string
{
    case FollowUpNeeded = 'follow_up_needed';
    case LocationUpdateSent = 'location_update_sent';
    case CompletionSent = 'completion_sent';

    public function label(): string
    {
        return match ($this) {
            self::FollowUpNeeded => 'Follow-Up Needed',
            self::LocationUpdateSent => 'Location Update Sent',
            self::CompletionSent => 'Completion Sent',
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

    public function icon(): string
    {
        return match ($this) {
            self::FollowUpNeeded => 'heroicon-o-clock',
            self::LocationUpdateSent, self::CompletionSent => 'heroicon-o-envelope',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s): array => [$s->value => $s->label()])->all();
    }
}

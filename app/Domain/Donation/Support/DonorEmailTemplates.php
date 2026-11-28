<?php

declare(strict_types=1);

namespace App\Domain\Donation\Support;

use App\Domain\Donation\Models\CommunicationStatus;
use App\Domain\Donation\Models\Donation;
use App\Domain\Project\Models\Project;

/**
 * The three emails Donor Care sends (client document, 28 November 2026),
 * each a starting draft that Donor Care reads and edits before sending:
 *
 * - Location update: Operations has assigned the well's location.
 * - Completion update: the well is finished; photos go as attachments.
 * - Clarification: Operations needs something from the donor.
 *
 * The wording is a first draft for the charity to replace with its own.
 */
final class DonorEmailTemplates
{
    public const LOCATION = 'location_update';

    public const COMPLETION = 'completion_update';

    public const CLARIFICATION = 'clarification';

    /** @return array<string, string> */
    public static function options(): array
    {
        return [
            self::LOCATION => 'Location update',
            self::COMPLETION => 'Project completion update',
            self::CLARIFICATION => 'Clarification / follow-up',
        ];
    }

    /** Where Donor Care stands with the donor once this email has gone. */
    public static function statusAfter(?string $template): ?CommunicationStatus
    {
        return match ($template) {
            self::LOCATION => CommunicationStatus::LocationUpdateSent,
            self::COMPLETION => CommunicationStatus::CompletionSent,
            self::CLARIFICATION => CommunicationStatus::FollowUpNeeded,
            default => null,
        };
    }

    /** @return array{subject: string, body: string} */
    public static function draft(string $template, Donation $donation, ?Project $project): array
    {
        $donor = trim((string) $donation->donor_name) !== '' ? $donation->donor_name : 'friend';
        $charity = (string) config('wms.agreement.charity');
        $well = $project?->project_id ?? 'your well';
        $place = $project ? self::place($project) : null;
        $item = $donation->sponsorshipItem?->external_name;
        $thanks = "With heartfelt thanks,\n{$charity}";

        return match ($template) {
            self::LOCATION => [
                'subject' => "Your well {$well} has a location",
                'body' => "Dear {$donor},\n\n"
                    .'Thank you again for your gift'.($item ? " ({$item})" : '').".\n\n"
                    ."We are pleased to tell you that your well {$well} has been assigned a location"
                    .($place ? ": {$place}" : '').".\n\n"
                    ."Our partners will now prepare the work, and we will write to you again when your well is complete.\n\n"
                    .$thanks,
            ],
            self::COMPLETION => [
                'subject' => "Your well {$well} is complete",
                'body' => "Dear {$donor},\n\n"
                    ."We are delighted to tell you that your well {$well}"
                    .($place ? " in {$place}" : '')
                    .' has been completed'
                    .($project?->completed_at ? ' on '.$project->completed_at->format('j F Y') : '')
                    .".\n\n"
                    .($donation->dedication ? "It carries your dedication: \"{$donation->dedication}\".\n\n" : '')
                    ."We have attached photos of the finished well. Thank you for bringing clean water to this community.\n\n"
                    .$thanks,
            ],
            default => [
                'subject' => "A question about your gift {$donation->reference}",
                'body' => "Dear {$donor},\n\n"
                    ."Thank you for your gift {$donation->reference}. So that we can put it to work as you intended, could you please help us with the following:\n\n"
                    ."[Write the question here]\n\n"
                    ."You can simply reply to this email.\n\n"
                    .$thanks,
            ],
        };
    }

    /** "Islamkot, Tharparkar, Sindh, Pakistan", from what the well has. */
    public static function place(Project $project): ?string
    {
        $parts = array_filter([
            $project->village,
            $project->district,
            $project->region?->name,
            $project->country?->name,
        ], fn (?string $part): bool => filled($part));

        return $parts === [] ? null : implode(', ', $parts);
    }
}

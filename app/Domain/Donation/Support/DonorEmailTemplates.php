<?php

declare(strict_types=1);

namespace App\Domain\Donation\Support;

use App\Domain\Donation\Models\CommunicationStatus;
use App\Domain\Donation\Models\Donation;
use App\Domain\Project\Models\Project;

/**
 * The three emails Donor Care sends from a donation (the client's Donor
 * Care workflow, 28 November 2026, "Proposed Email Templates"). Each is a
 * starting point: the subject and message stay editable before sending.
 */
final class DonorEmailTemplates
{
    public const LOCATION_UPDATE = 'location_update';

    public const COMPLETION_UPDATE = 'completion_update';

    public const CLARIFICATION = 'clarification';

    /** @return array<string, string> */
    public static function options(): array
    {
        return [
            self::LOCATION_UPDATE => 'Location Update',
            self::COMPLETION_UPDATE => 'Project Completion Update',
            self::CLARIFICATION => 'Clarification / Follow-up',
        ];
    }

    public static function label(?string $template): ?string
    {
        return $template === null ? null : (self::options()[$template] ?? null);
    }

    /** What sending this template tells the team about the follow-up. */
    public static function statusAfterSending(?string $template): ?CommunicationStatus
    {
        return match ($template) {
            self::LOCATION_UPDATE => CommunicationStatus::LocationUpdateSent,
            self::COMPLETION_UPDATE => CommunicationStatus::CompletionSent,
            // Asking the donor something leaves an answer to chase.
            self::CLARIFICATION => CommunicationStatus::FollowUpNeeded,
            default => null,
        };
    }

    public static function subject(string $template, Donation $donation, ?Project $project): string
    {
        $well = $project ? " {$project->project_id}" : '';

        return match ($template) {
            self::LOCATION_UPDATE => "Your well{$well} has a location",
            self::COMPLETION_UPDATE => "Your well{$well} is complete",
            default => "A question about your donation {$donation->reference}",
        };
    }

    public static function body(string $template, Donation $donation, ?Project $project): string
    {
        $name = filled($donation->donor_name) ? $donation->donor_name : 'friend';
        $charity = (string) config('wms.agreement.charity', config('app.name'));

        $text = match ($template) {
            self::LOCATION_UPDATE => "We are pleased to let you know that the well your donation {$donation->reference} funds has been given its location.\n\n"
                .self::details($project)
                ."\n\nWe will write again when the well is complete.",
            self::COMPLETION_UPDATE => "We are delighted to tell you that the well your donation {$donation->reference} funds is complete"
                .($project?->completed_at ? ' ('.$project->completed_at->format('d M Y').')' : '').".\n\n"
                .self::details($project)
                ."\n\nPhotos and documents from the project are attached.",
            default => "Thank you for your donation {$donation->reference}. To make sure it is used as you intended, we need a little more information from you:\n\n"
                ."[What we need to know]\n\n"
                .'You can reply to this email with the details.',
        };

        return "Dear {$name},\n\n{$text}\n\nWith thanks,\n{$charity}";
    }

    /** The well and where it is, as far as it is known. */
    private static function details(?Project $project): string
    {
        if ($project === null) {
            return '';
        }

        $where = collect([
            $project->village,
            $project->district,
            $project->region?->name,
            $project->country?->name,
        ])->filter()->implode(', ');

        return collect([
            'Well: '.$project->project_id.($project->wellType ? ' ('.$project->wellType->name.')' : ''),
            $where !== '' ? 'Location: '.$where : null,
        ])->filter()->implode("\n");
    }
}

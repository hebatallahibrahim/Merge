<?php

declare(strict_types=1);

namespace App\Domain\Report\Actions;

use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Report\Models\ProjectReport;
use App\Enums\UserRole;
use App\Models\User;

/**
 * Records that a report went out, to whom and when. Donor Care manages
 * report status (the workbook's roles sheet), with Operations; neither
 * changes the record the report is made from.
 *
 * Allowed on an archived well: the donor report can fall due after the
 * record is archived.
 */
final readonly class MarkReportSent
{
    public function handle(ProjectReport $report, User $user, ?string $sentTo = null, ?string $note = null): ProjectReport
    {
        if (! self::maySend($user)) {
            throw InvalidProjectTransition::notAuthorisedForReport();
        }

        if ($report->isSent()) {
            throw InvalidProjectTransition::reportAlreadySent($report->typeLabel());
        }

        $report->forceFill([
            'status' => ProjectReport::SENT,
            'sent_at' => now(),
            'sent_by' => $user->getKey(),
            'sent_to' => filled($sentTo) ? trim($sentTo) : null,
            'note' => filled($note) ? trim($note) : $report->note,
            'reported_at' => today(),
        ])->save();

        return $report;
    }

    public static function maySend(?User $user): bool
    {
        $role = $user?->role;

        return $role !== null && ($role === UserRole::DonorCare || $role->managesProjects());
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Project\Actions;

use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\ProjectFollowUp;
use Illuminate\Support\Facades\Auth;

/**
 * Records what a post-handover visit found.
 *
 * Allowed on an archived well: the workbook keeps post-handover
 * follow-up "active separately" from closure and archiving, since it
 * only starts once the well is handed over.
 */
final readonly class RecordFollowUp
{
    /**
     * @param  array{operational_status: string, visited_on?: string|null, maintenance_contact?: string|null,
     *               warranty_until?: string|null, findings?: string|null, repair_action?: string|null, report_link?: string|null}  $data
     */
    public function handle(ProjectFollowUp $followUp, array $data): ProjectFollowUp
    {
        if (! array_key_exists($data['operational_status'] ?? '', ProjectFollowUp::STATUSES)) {
            throw InvalidProjectTransition::followUpIncomplete();
        }

        // A well that does not fully work needs to say what is being done.
        if (in_array($data['operational_status'], ['partly_operational', 'not_operational'], true) && blank($data['repair_action'] ?? null)) {
            throw InvalidProjectTransition::repairActionRequired();
        }

        $followUp->fill([
            'operational_status' => $data['operational_status'],
            'visited_on' => $data['visited_on'] ?? today()->toDateString(),
            'maintenance_contact' => $data['maintenance_contact'] ?? null,
            'warranty_until' => $data['warranty_until'] ?? null,
            'findings' => $data['findings'] ?? null,
            'repair_action' => $data['repair_action'] ?? null,
            'report_link' => $data['report_link'] ?? null,
            'recorded_by' => Auth::id(),
        ])->save();

        return $followUp;
    }
}

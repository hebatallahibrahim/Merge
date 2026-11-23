<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Support;

use App\Domain\Engineering\Models\FieldFormRecord;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Engineering\Models\StageDeliverableSubmission;
use App\Notifications\TeamNotifier;
use Illuminate\Support\Facades\Auth;

/**
 * Ties a field form to the evidence its stage asks for.
 *
 * Where an evidence item names a form (stage_deliverable_definitions.
 * form_code), handing that form in on screen hands the item in, the same
 * as uploading the paper sheet did. Taking the form back takes the
 * evidence back with it.
 */
final readonly class FieldFormEvidence
{
    public function __construct(private TeamNotifier $notifier) {}

    public function handIn(FieldFormRecord $record): void
    {
        $stage = $record->stage;

        // A settled stage has had its review; nothing more is owed to it.
        if ($stage === null || $stage->isSettled()) {
            return;
        }

        $definitions = $stage->applicableDefinitions()->where('form_code', $record->form_code);

        if ($definitions->isEmpty()) {
            return;
        }

        $wasOwing = $stage->missingDeliverables() !== [];

        foreach ($definitions as $definition) {
            // One record is one piece of evidence, however often it is
            // revised and handed in again.
            $counted = $this->submissionsFor($record)
                ->where('definition_id', $definition->getKey())
                ->where(fn ($q) => $q->where('is_accepted', true)->orWhereNull('reviewed_at'))
                ->exists();

            if ($counted) {
                continue;
            }

            StageDeliverableSubmission::create([
                'project_engineering_stage_id' => $stage->getKey(),
                'definition_id' => $definition->getKey(),
                'metadata' => [
                    'source' => 'form',
                    'form_record_id' => $record->getKey(),
                    'location' => $record->reference(),
                ],
                'submitted_by' => Auth::id(),
            ]);
        }

        // Evidence arriving means the stage is under way, and new evidence
        // after a rejection puts it back in hand (as SubmitStageDeliverable).
        if (in_array($stage->status, [ProjectEngineeringStage::PENDING, ProjectEngineeringStage::REJECTED], true)) {
            $stage->forceFill([
                'status' => ProjectEngineeringStage::IN_PROGRESS,
                'started_at' => now(),
            ])->save();
        }

        if ($stage->is_approval_gate && $wasOwing && $stage->missingDeliverables() === []) {
            $this->notifier->readyForApproval($stage);
        }
    }

    /**
     * The form went back to its author, so what it handed in no longer
     * counts. Evidence already accepted with an approved stage stays.
     */
    public function withdraw(FieldFormRecord $record, string $why): void
    {
        $this->submissionsFor($record)
            ->whereNull('reviewed_at')
            ->update([
                'is_accepted' => false,
                'reviewed_by' => Auth::id(),
                'reviewed_at' => now(),
                'review_note' => $why,
            ]);
    }

    private function submissionsFor(FieldFormRecord $record)
    {
        return StageDeliverableSubmission::query()
            ->where('project_engineering_stage_id', $record->project_engineering_stage_id)
            ->where('metadata->form_record_id', $record->getKey());
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Actions;

use App\Domain\Engineering\Models\FieldFormRecord;
use App\Domain\Engineering\Support\FieldFormEvidence;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\States\Cancelled;
use App\Domain\Project\States\Closed;
use Illuminate\Support\Facades\DB;

/**
 * Reopens a handed-in form as its next revision.
 *
 * The sheet carries "Record ID / revision" for this: a record is
 * corrected by revising it, not by writing over what was signed. The
 * signature is cleared with it, since it was given to the earlier
 * answers.
 */
final readonly class ReviseFieldForm
{
    public function __construct(private FieldFormEvidence $evidence) {}

    public function handle(FieldFormRecord $record): FieldFormRecord
    {
        if ($record->isEditable()) {
            throw InvalidProjectTransition::formNotHandedIn($record->reference());
        }

        $project = $record->project;

        if ($project->status instanceof Closed || $project->status instanceof Cancelled) {
            throw InvalidProjectTransition::projectFinished();
        }

        return DB::transaction(function () use ($record) {
            $this->evidence->withdraw($record, "{$record->reference()} was reopened for revision.");

            $record->forceFill([
                'status' => FieldFormRecord::DRAFT,
                'revision' => $record->revision + 1,
                'checked_by' => null,
                'checked_at' => null,
                'check_note' => null,
            ])->save();

            return $record;
        });
    }
}

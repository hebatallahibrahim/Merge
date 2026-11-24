<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Actions;

use App\Domain\Engineering\Models\FieldFormRecord;
use App\Domain\Engineering\Support\FieldFormCatalogue;
use App\Domain\Engineering\Support\FieldFormEvidence;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The second signature on a field form: checked, or sent back.
 *
 * The sheets name two kinds of signer. "Checked by" is anyone who works
 * the engineering checklist; "Approving engineer" (E04, E09, E15, E17) is
 * Engineering alone. Either way it is someone other than whoever recorded
 * the form. A partner records, and never signs its own work off.
 */
final readonly class CheckFieldForm
{
    public function __construct(private FieldFormEvidence $evidence) {}

    public function handle(FieldFormRecord $record, User $user, bool $accept, ?string $note = null): FieldFormRecord
    {
        if ($record->status !== FieldFormRecord::SUBMITTED) {
            throw InvalidProjectTransition::formNotAwaitingCheck($record->reference());
        }

        if (! self::maySign($record, $user)) {
            throw InvalidProjectTransition::notAuthorisedForForm($record->reference());
        }

        $note = filled($note) ? trim($note) : null;

        if (! $accept && $note === null) {
            throw InvalidProjectTransition::returnReasonRequired();
        }

        return DB::transaction(function () use ($record, $user, $accept, $note) {
            $record->forceFill([
                'status' => $accept ? FieldFormRecord::CHECKED : FieldFormRecord::RETURNED,
                'checked_by' => $user->getKey(),
                'checked_at' => now(),
                'check_note' => $note,
            ])->save();

            if (! $accept) {
                $this->evidence->withdraw($record, "{$record->reference()} was returned: {$note}");
            }

            return $record;
        });
    }

    public static function maySign(FieldFormRecord $record, ?User $user): bool
    {
        $role = $user?->role;

        // The second signature is a second person: never the one who
        // recorded the form.
        if ($role === null || (int) $record->recorded_by === (int) $user->getKey()) {
            return false;
        }

        return ($record->form()['signer'] ?? null) === FieldFormCatalogue::SIGNER_ENGINEER
            ? $role->approvesEngineering()
            : $role->approvesEngineering() || $role->managesProjects();
    }
}

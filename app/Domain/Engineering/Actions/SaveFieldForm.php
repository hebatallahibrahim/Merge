<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Actions;

use App\Domain\Engineering\Models\FieldFormRecord;
use App\Domain\Engineering\Support\FieldFormCatalogue;
use App\Domain\Engineering\Support\FieldFormEvidence;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\Project;
use App\Domain\Project\States\Cancelled;
use App\Domain\Project\States\Closed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Saves one engineering field form, as a draft or handed in.
 *
 * A draft can be saved half-filled and come back to: a drilling shift is
 * logged as it goes. Handing it in fixes the answers and asks for the
 * second signature; where the stage's evidence list names this form, it
 * also counts as that evidence (FieldFormEvidence).
 */
final readonly class SaveFieldForm
{
    /** Asked on every form in place of the sheet's section A. */
    private const RECORD_FIELDS = ['asset_id', 'district'];

    public function __construct(private FieldFormEvidence $evidence) {}

    /**
     * @param  array<string, mixed>  $answers  As the screen sends them, keyed by field.
     * @param  FieldFormRecord|null  $record  The record being edited; null starts a new one.
     */
    public function handle(
        Project $project,
        string $code,
        array $answers,
        ?FieldFormRecord $record = null,
        bool $submit = false,
        ?string $recordedByName = null,
    ): FieldFormRecord {
        $form = FieldFormCatalogue::find($code) ?? throw InvalidProjectTransition::formUnknown($code);

        if ($project->status instanceof Closed || $project->status instanceof Cancelled) {
            throw InvalidProjectTransition::projectFinished();
        }

        if ($record !== null && ! $record->isEditable()) {
            throw InvalidProjectTransition::formNotEditable($record->reference());
        }

        $data = self::tidy($form, $answers);

        if ($submit && ! self::hasAnswers($form, $data)) {
            throw InvalidProjectTransition::formEmpty();
        }

        return DB::transaction(function () use ($project, $form, $data, $record, $submit, $recordedByName) {
            $record ??= new FieldFormRecord([
                'project_id' => $project->getKey(),
                'form_code' => $form['code'],
                'form_revision' => FieldFormCatalogue::REVISION,
                'record_no' => $this->nextNumber($project, $form['code']),
                'project_engineering_stage_id' => $form['stage'] === null ? null
                    : $project->engineeringStages()->where('stage', $form['stage']->value)->value('id'),
                'recorded_by' => Auth::id(),
            ]);

            $record->fill([
                'data' => $data,
                'recorded_by_name' => filled($recordedByName) ? trim($recordedByName) : $record->recorded_by_name,
                'status' => $submit ? FieldFormRecord::SUBMITTED : ($record->status ?? FieldFormRecord::DRAFT),
                'submitted_at' => $submit ? now() : $record->submitted_at,
            ]);

            if ($submit) {
                // A corrected form starts its check afresh.
                $record->fill(['checked_by' => null, 'checked_at' => null, 'check_note' => null]);
            }

            $record->save();

            if ($submit) {
                $this->evidence->handIn($record);
            }

            return $record;
        });
    }

    /**
     * Records are numbered per project and form. The project row is
     * locked while the next number is read, so two people saving the same
     * form at once cannot both be given it; the unique index is the
     * backstop where the database does not lock (SQLite).
     */
    private function nextNumber(Project $project, string $code): int
    {
        Project::whereKey($project->getKey())->lockForUpdate()->first();

        return (int) FieldFormRecord::where('project_id', $project->getKey())
            ->where('form_code', $code)
            ->max('record_no') + 1;
    }

    /**
     * Keeps only what the form asks for, in the form's own shape. Blank
     * rows of a log are dropped; the rows the sheet prints itself (E14's
     * tests, E16's checklist) are kept even when unanswered.
     *
     * @param  array<string, mixed>  $form
     * @param  array<string, mixed>  $answers
     * @return array<string, mixed>
     */
    private static function tidy(array $form, array $answers): array
    {
        $data = [];

        foreach (self::RECORD_FIELDS as $key) {
            $data[$key] = self::scalar($answers[$key] ?? null);
        }

        foreach (FieldFormCatalogue::fields($form) as $field) {
            $value = $answers[$field['key']] ?? null;

            if ($field['type'] !== 'table') {
                $data[$field['key']] = self::scalar($value);

                continue;
            }

            $rows = [];

            foreach (array_values(is_array($value) ? $value : []) as $i => $row) {
                $clean = [];

                foreach ($field['columns'] as $c => $column) {
                    $clean[$column['key']] = self::scalar($row[$column['key']] ?? null);

                    // The printed first column is the sheet's, not the user's.
                    if ($c === 0 && $field['rows'] !== null) {
                        $clean[$column['key']] = $field['rows'][$i] ?? $clean[$column['key']];
                    }
                }

                if ($field['rows'] !== null || array_filter($clean, fn ($v) => $v !== null) !== []) {
                    $rows[] = $clean;
                }
            }

            $data[$field['key']] = $field['rows'] !== null ? array_slice($rows, 0, count($field['rows'])) : $rows;
        }

        return $data;
    }

    /** Whether anything on the sheet itself was answered. */
    private static function hasAnswers(array $form, array $data): bool
    {
        foreach (FieldFormCatalogue::fields($form) as $field) {
            $value = $data[$field['key']] ?? null;

            if ($field['type'] !== 'table') {
                if ($value !== null) {
                    return true;
                }

                continue;
            }

            foreach ((array) $value as $row) {
                // The printed first column does not count as an answer.
                $answers = $field['rows'] !== null ? array_slice($row, 1) : $row;

                if (array_filter($answers, fn ($v) => $v !== null) !== []) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function scalar(mixed $value): ?string
    {
        if (is_array($value) || is_object($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}

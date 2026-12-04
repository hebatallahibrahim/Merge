<?php

declare(strict_types=1);

namespace App\Domain\Project\Support;

use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\FieldFormRecord;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Engineering\Models\WellTypeStage;
use App\Domain\Project\Models\Project;
use App\Domain\Project\States\Cancelled;
use App\Domain\Report\Models\ProjectReport;
use Illuminate\Support\Collection;

/**
 * What a well's record should hold before it is archived.
 *
 * The client's list: the survey, the drilling and testing records,
 * technical acceptance, handover evidence, the final project report, the
 * financial reconciliation and the donor impact report. The system sees
 * the first four and the reconciliation for itself. The final report and
 * the donor report are not produced here yet, so whoever archives
 * confirms them by hand.
 *
 * A cancelled well never reached most of this, so it is asked only for
 * what still applies to it.
 */
final class ArchiveChecklist
{
    /** The report each confirmation stands for, where the system holds one. */
    private const REPORTS = [
        'final_report' => ProjectReport::FINAL,
        'donor_report' => ProjectReport::DONOR_IMPACT,
    ];

    /**
     * Confirmed by hand only where the well has no such report in the
     * system (wells closed before reports were booked); otherwise the
     * report itself is checked.
     */
    private const CONFIRMATIONS = [
        'final_report' => 'The final project report is filed',
        'donor_report' => 'The donor impact report has been sent',
    ];

    /**
     * What the system checks, with the result for this well.
     *
     * @return list<array{key: string, label: string, ok: bool, detail: ?string}>
     */
    public static function checks(Project $project): array
    {
        $checks = [];

        if (! $project->status instanceof Cancelled) {
            $stages = $project->engineeringStages()->get()->keyBy(fn (ProjectEngineeringStage $s): string => $s->stage->value);

            $checks[] = self::stages('survey', 'Survey record', $stages, [
                EngineeringStage::HydrogeologicalSurvey,
            ]);
            $checks[] = self::stages('drilling_and_testing', 'Drilling and testing records', $stages, [
                EngineeringStage::DrillingAndCompletion,
                EngineeringStage::DevelopmentAndPumpingTest,
                EngineeringStage::WaterQualityTesting,
            ]);
            $checks[] = self::stages('technical_acceptance', 'Technical acceptance', $stages, [
                EngineeringStage::TechnicalAcceptance,
            ]);
            $checks[] = self::stages('handover', 'Handover evidence', $stages, [
                EngineeringStage::Handover,
            ]);
        }

        // Finance's final reconciliation, on every well, cancelled or not:
        // money given for a well has to be accounted for either way.
        $reconciled = $project->isReconciled();
        $checks[] = [
            'key' => 'financial_reconciliation',
            'label' => 'Financial reconciliation',
            'ok' => $reconciled,
            'detail' => $reconciled ? null : 'The final reconciliation is not approved yet: '.$project->reconciliationStatus()->label().'.',
        ];

        // A form left half-way would be locked half-way.
        $unsigned = $project->fieldFormRecords()
            ->where('status', '!=', FieldFormRecord::CHECKED)
            ->get()
            ->map(fn (FieldFormRecord $r): string => $r->reference());

        $checks[] = [
            'key' => 'field_forms',
            'label' => 'Field forms all checked',
            'ok' => $unsigned->isEmpty(),
            'detail' => $unsigned->isEmpty() ? null : 'Not yet checked: '.$unsigned->implode(', ').'.',
        ];

        // The final and donor reports, where the system holds them: sent?
        if (! $project->status instanceof Cancelled) {
            foreach (self::REPORTS as $key => $type) {
                $reports = $project->reports()->where('type', $type)->get();

                if ($reports->isEmpty()) {
                    continue;
                }

                $unsent = $reports->reject(fn (ProjectReport $r): bool => $r->isSent());

                $checks[] = [
                    'key' => $key,
                    'label' => ProjectReport::TYPES[$type],
                    'ok' => $unsent->isEmpty(),
                    'detail' => $unsent->isEmpty() ? null : 'Not sent yet; due '.$unsent->first()->due_date?->format('d M Y').'.',
                ];
            }
        }

        return $checks;
    }

    /** @return array<string, string> what the archiver confirms by hand, for this well */
    public static function confirmations(Project $project): array
    {
        // Nothing was delivered on a cancelled well, so there is nothing to report on.
        if ($project->status instanceof Cancelled) {
            return [];
        }

        return array_filter(
            self::CONFIRMATIONS,
            fn (string $key): bool => ! $project->reports()->where('type', self::REPORTS[$key])->exists(),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * Everything still missing, worded for the person archiving.
     *
     * @param  array<int, string>  $confirmed  Keys of the confirmations ticked.
     * @return list<string>
     */
    public static function gaps(Project $project, array $confirmed): array
    {
        $gaps = [];

        foreach (self::checks($project) as $check) {
            if (! $check['ok']) {
                $gaps[] = $check['label'].($check['detail'] ? " ({$check['detail']})" : '');
            }
        }

        foreach (self::confirmations($project) as $key => $label) {
            if (! in_array($key, $confirmed, true)) {
                $gaps[] = "Not confirmed: {$label}";
            }
        }

        return $gaps;
    }

    /**
     * A stage counts once it is signed off or waived. One the well never
     * goes through, or an optional one, owes nothing.
     *
     * @param  Collection<string, ProjectEngineeringStage>  $stages
     * @param  list<EngineeringStage>  $wanted
     * @return array{key: string, label: string, ok: bool, detail: ?string}
     */
    private static function stages(string $key, string $label, $stages, array $wanted): array
    {
        $open = [];

        foreach ($wanted as $stage) {
            $row = $stages->get($stage->value);

            if ($row === null || $row->requirement !== WellTypeStage::REQUIRED || $row->isSettled()) {
                continue;
            }

            $open[] = $stage->label();
        }

        return [
            'key' => $key,
            'label' => $label,
            'ok' => $open === [],
            'detail' => $open === [] ? null : 'Not signed off: '.implode(', ', $open).'.',
        ];
    }
}

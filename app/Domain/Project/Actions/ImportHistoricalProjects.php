<?php

declare(strict_types=1);

namespace App\Domain\Project\Actions;

use App\Domain\Document\Models\ProjectDocument;
use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Engineering\Models\WellTypeStage;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Payment\Models\ProjectPayment;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\Region;
use App\Domain\Project\Models\WellType;
use App\Domain\Project\Support\ProjectIdGenerator;
use Illuminate\Support\Facades\DB;

/**
 * Loads completed work that predates the system, from a workbook of four
 * sheets: projects, payments, engineering stages and documents.
 *
 * Two decisions worth knowing about.
 *
 * Nothing is written until every sheet has been checked. A half-loaded
 * import is worse than none, because the half that landed has to be
 * found and removed by hand.
 *
 * Lookups are by name, matched case-insensitively and ignoring
 * surrounding space, because these workbooks are typed by people. A name
 * that does not match is reported with its row number rather than
 * quietly skipped.
 */
final class ImportHistoricalProjects
{
    /** @var array<int, string> */
    private array $errors = [];

    /** @var array<string, Project> */
    private array $created = [];

    public function __construct(private readonly ProjectIdGenerator $ids)
    {
    }

    /**
     * @param  array<int, array<string, mixed>>  $projects
     * @param  array<int, array<string, mixed>>  $payments
     * @param  array<int, array<string, mixed>>  $engineering
     * @param  array<int, array<string, mixed>>  $documents
     * @return array{imported: int, errors: array<int, string>}
     */
    public function handle(
        array $projects,
        array $payments = [],
        array $engineering = [],
        array $documents = [],
        bool $dryRun = false,
    ): array {
        $this->errors = [];
        $this->created = [];

        DB::beginTransaction();

        try {
            foreach ($projects as $i => $row) {
                $this->importProject($row, $i + 2);
            }

            foreach ($payments as $i => $row) {
                $this->importPayment($row, $i + 2);
            }

            foreach ($engineering as $i => $row) {
                $this->importEngineering($row, $i + 2);
            }

            foreach ($documents as $i => $row) {
                $this->importDocument($row, $i + 2);
            }

            if ($this->errors !== [] || $dryRun) {
                DB::rollBack();

                return ['imported' => 0, 'errors' => $this->errors];
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            return ['imported' => 0, 'errors' => [$e->getMessage()]];
        }

        return ['imported' => count($this->created), 'errors' => []];
    }

    private function importProject(array $row, int $line): void
    {
        $country = $this->find(Country::class, 'name', $row['country'] ?? null);
        $wellType = $this->find(WellType::class, 'name', $row['well_type'] ?? null);

        if ($country === null) {
            $this->errors[] = "Projects row {$line}: country not recognised — ".($row['country'] ?? 'blank');
        }

        if ($wellType === null) {
            $this->errors[] = "Projects row {$line}: project type not recognised — ".($row['well_type'] ?? 'blank');
        }

        $partner = null;
        if (! empty($row['partner'])) {
            $partner = $this->find(Implementer::class, 'name', $row['partner']);

            if ($partner === null) {
                $this->errors[] = "Projects row {$line}: partner not recognised — {$row['partner']}";
            }
        }

        if ($country === null || $wellType === null) {
            return;
        }

        $region = null;
        if (! empty($row['region'])) {
            $region = Region::where('country_id', $country->getKey())
                ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim((string) $row['region']))])
                ->first();
        }

        $projectId = trim((string) ($row['project_id'] ?? ''));

        if ($projectId === '') {
            $projectId = $this->ids->generate($country, $wellType);
        } elseif (Project::where('project_id', $projectId)->exists()) {
            $this->errors[] = "Projects row {$line}: {$projectId} already exists.";

            return;
        }

        $project = Project::create([
            'project_id' => $projectId,
            'entry_source' => 'imported',
            'well_type_id' => $wellType->getKey(),
            'country_id' => $country->getKey(),
            'region_id' => $region?->getKey(),
            'implementer_id' => $partner?->getKey(),
            'village' => $row['village'] ?? null,
            'status' => $row['status'] ?? 'closed',
            'payment_status' => $row['payment_status'] ?? 'fully_funded',
            'contracted_amount' => $this->number($row['contracted_amount'] ?? null),
            'amount_received' => $this->number($row['amount_received'] ?? null) ?? 0,
            'actual_depth' => $this->number($row['actual_depth'] ?? null),
            'completed_at' => $this->date($row['completed_at'] ?? null),
            'closed_at' => $this->date($row['closed_at'] ?? null),
            'historical_donor_name' => $row['donor_name'] ?? null,
            'dedication' => $row['dedication'] ?? null,
            'entry_note' => $row['note'] ?? null,
        ]);

        $this->buildStages($project);

        $this->created[$projectId] = $project;
    }

    /**
     * Every stage is created so the checklist is complete, then the
     * engineering sheet marks the ones that actually happened.
     */
    private function buildStages(Project $project): void
    {
        foreach (EngineeringStage::cases() as $stage) {
            $requirement = WellTypeStage::requirementFor($project->wellType, $stage);

            ProjectEngineeringStage::create([
                'project_id' => $project->getKey(),
                'stage' => $stage->value,
                'sequence' => $stage->sequence(),
                'is_approval_gate' => $stage->isApprovalGate(),
                'is_recorded_outcome' => $stage->isRecordedOutcome(),
                'requirement' => $requirement,
                'status' => $requirement === WellTypeStage::NOT_APPLICABLE
                    ? ProjectEngineeringStage::NOT_APPLICABLE
                    : ProjectEngineeringStage::PENDING,
            ]);
        }
    }

    private function importPayment(array $row, int $line): void
    {
        $project = $this->project($row['project_id'] ?? null, 'Payments', $line);

        if ($project === null) {
            return;
        }

        ProjectPayment::create([
            'project_id' => $project->getKey(),
            'direction' => str_contains(mb_strtolower((string) ($row['direction'] ?? 'in')), 'out')
                ? ProjectPayment::DIRECTION_OUT
                : ProjectPayment::DIRECTION_IN,
            'amount' => $this->number($row['amount'] ?? null) ?? 0,
            'currency' => 'USD',
            'installment_percentage' => $this->number($row['installment_percentage'] ?? null),
            'occurred_at' => $this->date($row['occurred_at'] ?? null) ?? now(),
            'note' => $row['note'] ?? null,
        ]);
    }

    private function importEngineering(array $row, int $line): void
    {
        $project = $this->project($row['project_id'] ?? null, 'Engineering', $line);

        if ($project === null) {
            return;
        }

        $stage = $this->stage($row['stage'] ?? null);

        if ($stage === null) {
            $this->errors[] = "Engineering row {$line}: stage not recognised — ".($row['stage'] ?? 'blank');

            return;
        }

        $record = ProjectEngineeringStage::where('project_id', $project->getKey())
            ->where('stage', $stage->value)
            ->first();

        if ($record === null) {
            return;
        }

        $record->forceFill([
            'status' => $this->stageStatus($row['status'] ?? 'approved'),
            'completed_at' => $this->date($row['completed_at'] ?? null),
            'approved_at' => $this->date($row['completed_at'] ?? null),
            'note' => trim(($row['approved_by'] ?? '').' '.($row['note'] ?? '')) ?: null,
        ])->save();
    }

    private function importDocument(array $row, int $line): void
    {
        $project = $this->project($row['project_id'] ?? null, 'Documents', $line);

        if ($project === null) {
            return;
        }

        if (empty($row['url'])) {
            $this->errors[] = "Documents row {$line}: no link given. Files without a link are uploaded from the project screen instead.";

            return;
        }

        $stageRecord = null;
        if (! empty($row['stage'])) {
            $stage = $this->stage($row['stage']);

            if ($stage !== null) {
                $stageRecord = ProjectEngineeringStage::where('project_id', $project->getKey())
                    ->where('stage', $stage->value)
                    ->first();
            }
        }

        ProjectDocument::create([
            'project_id' => $project->getKey(),
            'engineering_stage_id' => $stageRecord?->getKey(),
            'title' => $row['title'] ?? 'Document',
            'type' => mb_strtolower(trim((string) ($row['type'] ?? 'report'))),
            'source' => ProjectDocument::SOURCE_LINK,
            'url' => $row['url'],
            'document_date' => $this->date($row['document_date'] ?? null),
            'note' => $row['note'] ?? null,
        ]);
    }

    // ---- helpers ------------------------------------------------

    private function project(?string $projectId, string $sheet, int $line): ?Project
    {
        $projectId = trim((string) $projectId);

        if ($projectId === '') {
            $this->errors[] = "{$sheet} row {$line}: no Project ID.";

            return null;
        }

        $project = $this->created[$projectId]
            ?? Project::where('project_id', $projectId)->first();

        if ($project === null) {
            $this->errors[] = "{$sheet} row {$line}: no project with ID {$projectId}.";
        }

        return $project;
    }

    /** @param class-string $model */
    private function find(string $model, string $column, ?string $value): mixed
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        return $model::whereRaw("LOWER({$column}) = ?", [mb_strtolower($value)])->first();
    }

    private function stage(?string $label): ?EngineeringStage
    {
        $label = mb_strtolower(trim((string) $label));

        if ($label === '') {
            return null;
        }

        foreach (EngineeringStage::cases() as $case) {
            if (mb_strtolower($case->label()) === $label || $case->value === $label) {
                return $case;
            }
        }

        return null;
    }

    private function stageStatus(string $value): string
    {
        return match (mb_strtolower(trim($value))) {
            'not applicable', 'not_applicable', 'n/a' => ProjectEngineeringStage::NOT_APPLICABLE,
            'rejected' => ProjectEngineeringStage::REJECTED,
            'pending' => ProjectEngineeringStage::PENDING,
            'in progress', 'in_progress' => ProjectEngineeringStage::IN_PROGRESS,
            default => ProjectEngineeringStage::APPROVED,
        };
    }

    private function number(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (float) str_replace([',', '$', ' '], '', (string) $value);
    }

    private function date(mixed $value): ?string
    {
        if (empty($value)) {
            return null;
        }

        try {
            return \Carbon\Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}

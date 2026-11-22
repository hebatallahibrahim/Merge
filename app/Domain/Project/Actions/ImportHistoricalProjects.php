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
use App\Domain\Project\Models\PaymentStatus;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\Region;
use App\Domain\Project\Models\WellType;
use App\Domain\Project\States\ProjectState;
use App\Domain\Project\Support\ProjectIdGenerator;
use Carbon\Carbon;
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

    public function __construct(private readonly ProjectIdGenerator $ids) {}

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

        // Read and checked before anything is written, so a bad cell is
        // reported with its row rather than surfacing as a database error
        // (an unknown stage) or landing silently as 0 or blank.
        $where = "Projects row {$line}";
        $status = $this->projectStatus($row['status'] ?? null, $where);
        $paymentStatus = $this->paymentStatus($row['payment_status'] ?? null, $where);
        $contracted = $this->number($row['contracted_amount'] ?? null, $where, 'cost');
        $received = $this->number($row['amount_received'] ?? null, $where, 'funds received');
        $depth = $this->number($row['actual_depth'] ?? null, $where, 'depth');
        $completedAt = $this->date($row['completed_at'] ?? null, $where, 'completion date');
        $closedAt = $this->date($row['closed_at'] ?? null, $where, 'close date');

        if ($country === null || $wellType === null || $this->hasErrorsFor($where)) {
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
            $projectId = $this->ids->generate();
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
            'status' => $status,
            'payment_status' => $paymentStatus,
            'contracted_amount' => $contracted,
            'amount_received' => $received ?? 0,
            'actual_depth' => $depth,
            'completed_at' => $completedAt,
            'closed_at' => $closedAt,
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

        $where = "Payments row {$line}";
        $amount = $this->number($row['amount'] ?? null, $where, 'amount');
        $percentage = $this->number($row['installment_percentage'] ?? null, $where, 'instalment percentage');
        $occurredAt = $this->date($row['occurred_at'] ?? null, $where, 'date');

        if ($this->hasErrorsFor($where)) {
            return;
        }

        ProjectPayment::create([
            'project_id' => $project->getKey(),
            'direction' => str_contains(mb_strtolower((string) ($row['direction'] ?? 'in')), 'out')
                ? ProjectPayment::DIRECTION_OUT
                : ProjectPayment::DIRECTION_IN,
            'amount' => $amount ?? 0,
            'currency' => 'USD',
            'installment_percentage' => $percentage,
            'occurred_at' => $occurredAt ?? now(),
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

        $completedAt = $this->date($row['completed_at'] ?? null, "Engineering row {$line}", 'completion date');

        $record->forceFill([
            'status' => $this->stageStatus($row['status'] ?? 'approved'),
            'completed_at' => $completedAt,
            'approved_at' => $completedAt,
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
            'document_date' => $this->date($row['document_date'] ?? null, "Documents row {$line}", 'date'),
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

    /**
     * A blank cell is no figure; anything else must read as one. Thousands
     * separators, "$" and spaces are allowed because people type them.
     */
    private function number(mixed $value, string $where, string $field): ?float
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $clean = str_replace([',', '$', ' '], '', (string) $value);

        if (! is_numeric($clean)) {
            $this->errors[] = "{$where}: {$field} is not a number: {$value}";

            return null;
        }

        return (float) $clean;
    }

    private function date(mixed $value, string $where, string $field): ?string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            $this->errors[] = "{$where}: {$field} is not a date: {$value}";

            return null;
        }
    }

    /** Accepts the stage's stored name or its label ("closed", "Country Assigned"). */
    private function projectStatus(mixed $value, string $where): string
    {
        $wanted = mb_strtolower(trim((string) $value));

        if ($wanted === '') {
            return 'closed';
        }

        foreach (ProjectState::all() as $name => $class) {
            $state = new $class(new Project);

            // The CRM wording too: sheets made before a stage was renamed
            // ("Country Assigned", now "Location Assigned") still use it.
            if (in_array($wanted, [mb_strtolower((string) $name), mb_strtolower($state->label()), mb_strtolower($state->crmLabel())], true)) {
                return (string) $name;
            }
        }

        $this->errors[] = "{$where}: stage not recognised: {$value}";

        return 'closed';
    }

    private function paymentStatus(mixed $value, string $where): string
    {
        $wanted = mb_strtolower(trim((string) $value));

        if ($wanted === '') {
            return PaymentStatus::FullyFunded->value;
        }

        foreach (PaymentStatus::cases() as $case) {
            if ($wanted === $case->value || $wanted === mb_strtolower($case->label())) {
                return $case->value;
            }
        }

        $this->errors[] = "{$where}: payment status not recognised: {$value}";

        return PaymentStatus::FullyFunded->value;
    }

    private function hasErrorsFor(string $where): bool
    {
        foreach ($this->errors as $error) {
            if (str_starts_with($error, $where.':')) {
                return true;
            }
        }

        return false;
    }
}

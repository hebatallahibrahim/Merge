<?php

namespace App\Crs\Imports;

use App\Crs\Actions\Projects\GenerateNextProjectSerialNo;
use App\Crs\Enums\ProjectStatus;
use App\Crs\Enums\ProjectSubPhase;
use App\Crs\Helpers\CountryHelper;
use App\Crs\Models\BeneficiaryType;
use App\Crs\Models\Category;
use App\Crs\Models\DonationCategory;
use App\Crs\Models\Goal;
use App\Crs\Models\Partner;
use App\Crs\Models\Project;
use App\Crs\Models\User;
use App\Crs\Support\ProjectSerialNo;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use RuntimeException;
use Throwable;

/**
 * Imports the CRS programs sheet (headers on row 6).
 *
 * How each row finds its project (first match wins):
 *   1. "ID" column      → the project with that id (use this to edit OLD projects that have no serial)
 *   2. "Serial No."     → the project with that serial
 *   3. nothing found    → a NEW project is created (serial from the sheet, or the next free one)
 *
 * There is deliberately NO matching by sub code / title: sub codes repeat across many projects,
 * so a row without ID or known serial is always treated as new.
 *
 * Every row is saved on its own (transaction), so a bad row is reported and skipped
 * without stopping or half-saving the rest of the sheet.
 */
class ProjectsImport implements ToCollection, WithHeadingRow, WithCalculatedFormulas, WithMultipleSheets
{
    public const HEADING_ROW = 6;

    public int $created = 0;
    public int $updated = 0;

    /** @var string[] */
    public array $errors = [];

    /** @var string[] */
    public array $warnings = [];

    /** serial → sheet row, to catch the same serial twice in one sheet */
    protected array $seenSerials = [];

    /** project id → sheet row, to catch the same project twice in one sheet */
    protected array $seenIds = [];

    /** @var string[] programs whose objection changed in this import */
    protected array $objectionChanges = [];

    public function headingRow(): int
    {
        return self::HEADING_ROW;
    }

    /** Only the first sheet holds the data. */
    public function sheets(): array
    {
        return [0 => $this];
    }

    public function collection(Collection $rows): void
    {
        $first = $rows->first();

        if ($first?->has('bulk_edit_workbook')) {
            $this->errors[] = 'Use Import Excel to review and apply changes from an Export for editing workbook.';

            return;
        }

        if (!$first || (!$first->has('project_title') && !$first->has('program_project_title'))) {
            $this->errors[] = 'Could not find the "Project Title" column on row ' . self::HEADING_ROW . '. Is this the right sheet?';

            return;
        }

        foreach ($rows as $index => $row) {
            $excelRow = self::HEADING_ROW + 1 + $index;

            try {
                $result = DB::transaction(fn () => $this->importRow($row->toArray(), $excelRow));
                match ($result) {
                    'created' => $this->created++,
                    'updated' => $this->updated++,
                    default => null,
                };
            } catch (Throwable $e) {
                $this->errors[] = "Row {$excelRow}: " . $this->friendlyError($e);
            }
        }

        $this->notifyObjectionChanges();
    }

    protected function importRow(array $row, int $excelRow): ?string
    {
        $row['program_project_title'] ??= $row['project_title'] ?? null;
        foreach (['current_status', 'classification', 'sub_sector', 'child_sector', 'for'] as $field) {
            $row['program_' . $field] ??= $row['project_' . $field] ?? null;
        }

        $title = trim((string) ($row['program_project_title'] ?? ''));
        $rawSerial = $row['serial_no'] ?? null;
        $rawId = $row['id'] ?? null;

        // Completely empty line
        if ($title === '' && blank($rawSerial) && blank($rawId)) {
            return null;
        }

        $serialNo = ProjectSerialNo::normalize($rawSerial);

        if ($serialNo !== null) {
            if (isset($this->seenSerials[$serialNo])) {
                throw new RuntimeException("Serial No. {$serialNo} is repeated in the sheet (first on row {$this->seenSerials[$serialNo]}).");
            }
            $this->seenSerials[$serialNo] = $excelRow;
        }

        // Only an explicit ID or serial links a row to an existing project — no guessing
        // by sub code / title (sub codes repeat across many projects).
        $project = $this->findProject($rawId, $serialNo, $excelRow);
        $projectAlreadyExists = $project !== null;

        if ($project && isset($this->seenIds[$project->id]) && $this->seenIds[$project->id] !== $excelRow) {
            throw new RuntimeException("This is the same project as row {$this->seenIds[$project->id]} (ID {$project->id}).");
        }
        if ($project) {
            $this->seenIds[$project->id] = $excelRow;
        }

        if (!$project && $title === '') {
            throw new RuntimeException('Project Title is empty.');
        }

        $data = $this->mapRow($row, $excelRow);
        $this->applyProgress($data, $project);

        $objection = $this->extractObjection($data, $excelRow);

        if ($project) {
            // Updating: an empty cell keeps the value already in the system.
            $data = array_filter($data, fn($value) => $value !== null && $value !== []);
            if (($data['status'] ?? null) === ProjectStatus::Draft) {
                $data['sub_phase'] = null;
            }
            $this->applyObjection($data, $objection, $project);   // new
            if ($serialNo !== null) {
                $data['serial_no'] = $serialNo; // gives an old project its serial
            }
            $project->fill($data)->save();
        } else {
            $data = array_filter($data, fn($value) => $value !== null);
            $this->applyObjection($data, $objection, $project);   // new
            $data['sub_code'] ??= 'Non';
            $data['donate_type'] ??= 'Cash';
            // A new project with an empty status cell starts as Pre-Approval
            // (the same value the legacy-status migration gives old NULL rows).
            $data['status'] ??= ProjectStatus::PreApproval;
            // No serial in the sheet → next free number in the project's own year (start date), e.g. a 2025 project gets "N.2025".
            $year = isset($data['start_date']) ? (int) substr((string) $data['start_date'], 0, 4) : null;
            $year = $year && $year >= ProjectSerialNo::MIN_YEAR && $year <= ProjectSerialNo::MAX_YEAR ? $year : null;
            $data['serial_no'] = $serialNo ?? app(GenerateNextProjectSerialNo::class)->handle($year);
            $project = Project::create($data);
            $this->trackObjection($project, $objection);
        }

        $this->syncGoals($project, $row['17_goals'] ?? $row['goals'] ?? null, $excelRow);
        $this->syncBeneficiaryTypes($project, $row['by_benefeciaries'] ?? $row['beneficiary_types'] ?? $row['beneficiaries'] ?? null, $excelRow);
        $this->saveNationalityImpact($project, $row);

        return $projectAlreadyExists ? 'updated' : 'created';
    }

    protected function findProject(mixed $rawId, ?string $serialNo, int $excelRow): ?Project
    {
        if (!blank($rawId)) {
            if (!is_numeric($rawId)) {
                throw new RuntimeException("ID \"{$rawId}\" is not a number.");
            }

            $id = (int) $rawId;

            if (isset($this->seenIds[$id])) {
                throw new RuntimeException("ID {$id} is repeated in the sheet (first on row {$this->seenIds[$id]}).");
            }
            $this->seenIds[$id] = $excelRow;

            $project = Project::find($id);

            if (!$project) {
                throw new RuntimeException("No project with ID {$id}.");
            }

            if ($serialNo !== null) {
                $owner = Project::withTrashed()->where('serial_no', $serialNo)->where('id', '!=', $id)->value('id');
                if ($owner) {
                    throw new RuntimeException("Serial No. {$serialNo} already belongs to project ID {$owner}.");
                }
            }

            return $project;
        }

        if ($serialNo !== null) {
            $project = Project::withTrashed()->where('serial_no', $serialNo)->first();

            if ($project?->trashed()) {
                throw new RuntimeException("Serial No. {$serialNo} belongs to a deleted project (ID {$project->id}). Restore it first or change the serial.");
            }

            if ($project) {
                return $project;
            }
        }

        return null;
    }

    public static function titleKey(?string $title): string
    {
        return preg_replace('/[^a-z0-9]/', '', Str::lower((string) $title));
    }

    /**
     * Sheet columns → project fields. Empty cells become null.
     */
    protected function mapRow(array $row, int $excelRow): array
    {
        $text = fn(string $key) => $this->text($row[$key] ?? null);
        $phase = $text('phase') ?? $text('program_current_status') ?? $text('status');
        $subPhase = $text('sub_phase');

        $categoryId = $this->categoryId(Category::class, $text('main_sector'), null);
        $subCategoryId = $this->categoryId(Category::class, $text('sub_sector'), $categoryId);
        $childCategoryId = $this->categoryId(Category::class, $text('child_sector'), $subCategoryId);

        $donationCategoryId = $this->categoryId(DonationCategory::class, $text('program_classification'), null);
        $donationSubCategoryId = $this->categoryId(DonationCategory::class, $text('program_sub_sector'), $donationCategoryId);
        $donationChildCategoryId = $this->categoryId(DonationCategory::class, $text('program_child_sector'), $donationSubCategoryId);

        foreach ($this->fuzzyMatches as [$typed, $matched]) {
            $this->warnings[] = "Row {$excelRow}: \"{$typed}\" was matched to \"{$matched}\" (not an exact name) — please check."; // BUG-051
        }
        $this->fuzzyMatches = [];

        foreach ([
            'Main Sector' => [$text('main_sector'), $categoryId],
            'Sub Sector' => [$text('sub_sector'), $subCategoryId],
            'Child_Sector' => [$text('child_sector'), $childCategoryId],
            'Project Classification' => [$text('program_classification'), $donationCategoryId],
            'Project Sub_Sector' => [$text('program_sub_sector'), $donationSubCategoryId],
            'Project Child_Sector' => [$text('program_child_sector'), $donationChildCategoryId],
        ] as $label => [$name, $id]) {
            if ($name !== null && !$id) {
                $this->warnings[] = "Row {$excelRow}: {$label} \"{$name}\" not found in the system — left empty.";
            }
        }

        $partnerId = null;
        if ($partnerName = $text('partner')) {
            $partnerId = Partner::withoutGlobalScopes()->whereRaw('LOWER(TRIM(name)) = ?', [Str::lower($partnerName)])->value('id');
            if (!$partnerId) {
                $partnerId = Partner::create(['name' => Str::limit($partnerName, 100, '')])->id;
                // Visible in the import summary so typos can be merged (BUG-051).
                $this->warnings[] = "Row {$excelRow}: new partner \"{$partnerName}\" was created — check it is not a misspelling.";
            }
        }

        $cashInkind = Str::lower((string) $text('cash_inkind'));
        $duration = Str::lower((string) $text('project_duration'));
        $programFor = Str::lower((string) $text('program_for'));
        $projectType = Str::lower((string) $text('project_type'));
        $sustainability = Str::lower((string) $text('sustainability'));

        return [
            'sub_code' => $text('submittable_code'),
            'title' => $text('program_project_title'),
            'start_date' => $this->transformDate($row['start_date'] ?? null),
            'end_date' => $this->transformDate($row['end_date'] ?? null),
            'region' => $this->normalizeRegion($text('region')),
            'country' => $this->countryCode($text('country'), $excelRow),
            'state' => ($state = $text('state')) !== null ? Str::limit(preg_replace('/\s+/', ' ', $state), 200, '') : null,
            'city_new' => ($city = $text('city')) ? array_values(array_filter(array_map('trim', preg_split('/[,\/]/', $city)))) : null,
            'description' => $text('description'),
            'office' => $this->normalizeOffice($text('office')),
            'partner_id' => $partnerId,
            'expected_individuals' => $this->numberOrWarn($row['expected_impact_individuals'] ?? null, 'Expected Impact Individuals', $excelRow), // BUG-053
            'expected_households' => $this->transformNumeric($row['expected_impact_households'] ?? null),

            'proposal' => $this->transformBoolean($row['proposal'] ?? null),
            'mou_fa' => $this->transformBoolean($row['signed_mou_fa'] ?? null),
            'interim_report' => $this->transformBoolean($row['interim_report_status'] ?? null),
            'interim_report_due_date' => $this->transformDate($row['interim_report_due_date_if_any'] ?? null),
            'objection' => $this->objectionFlag($row['objection'] ?? null, $excelRow),
            'objection_reason' => $text('objection_reason'),
            'report' => $this->transformBoolean($row['completion_report_status'] ?? null),
            'completion_report_due_date' => $this->transformDate($row['completion_report_due_date_if_any'] ?? null),

            'status' => $this->status($phase, $excelRow, $subPhase !== null),
            'sub_phase' => $subPhase,
            'why_pendding' => $text('progress_notes') ?? $text('remarks_notes_clarification'),
            'notes' => $text('notes') ?? $text('remarks_notes_clarification'),

            'award_amount' => $this->transformNumeric($row['total_grant'] ?? null),
            'donor_cost' => $this->transformNumeric($row['donor_cost'] ?? null),
            'cost_per_unit' => $this->transformNumeric($row['cost_per_unit'] ?? null),

            'donate_type' => $cashInkind === '' ? null : (str_contains(str_replace(['-', ' '], '', $cashInkind), 'inkind') ? 'In_kind' : 'Cash'),
            // Was read from "Program For" before — the duration lives in "Project Duration".
            'program_duration' => $duration === '' ? null : (str_contains($duration, 'close') ? 'closed_ended' : 'open_ended'),
            'program_for' => match (true) {
                str_contains($programFor, 'donor') => 'donor_driven',
                str_contains($programFor, 'need') => 'needs_driven',
                default => null,
            },
            'project_type' => $projectType === '' ? null : (str_contains($projectType, 'emergency') ? 'Emergency' : 'planned'),
            'sustainability' => $sustainability === '' ? null : (str_contains($sustainability, 'sustainable') ? 'Sustainable_Development' : 'Standard_Humanitarian_Response'),

            'category_id' => $categoryId,
            'sub_category_id' => $subCategoryId,
            'child_category_id' => $childCategoryId,

            'donation_category_id' => $donationCategoryId,
            'donation_sub_category_id' => $donationSubCategoryId,
            'donation_child_category_id' => $donationChildCategoryId,

            'donner_name' => $text('donor'),
            'destination' => $text('destination'),
            'donation_description' => $text('in_kind_description') ?? $text('description_2'),
            'container_order_num' => $this->transformNumeric($row['container_order'] ?? null),
            'valuation' => $this->transformNumeric($row['valuation'] ?? null),
            'bill_of_lading' => $text('bill_of_lading'),
            'handling' => $text('handling'),
            'shipping' => $text('shipping'),
            'tracking_link' => $text('tracking_link'),
            'valuation_link' => $text('valuation_link'),
            'tracking_number' => $text('tracking_number'),
            'delivery_confirmation' => $text('delivery_confirmation'),
            'distribution_cost' => $this->transformNumeric($row['distribution_cost'] ?? null),

            'documents_link' => $text('documents_link'),
            'media_link' => $text('media_link'),
            'air_link' => $text('air_link'),
            'program_report_link' => $text('project_report_dr_unit') ?? $text('project_report_d_r_unit'),
        ];
    }

    /**
     * Resolve total value from Excel column or sum male/female if total column is blank
     */
    protected function resolveExcelTotal(array $row, string $totalKey, string $maleKey, string $femaleKey): int
    {
        $hasBreakdown = (isset($row[$maleKey]) && is_numeric($row[$maleKey])) || (isset($row[$femaleKey]) && is_numeric($row[$femaleKey]));
        $sum = (int) ($row[$maleKey] ?? 0) + (int) ($row[$femaleKey] ?? 0);

        // The male / female breakdown wins; a total cell is only used when there is no
        // breakdown. A contradicting total is reported instead of being saved (BUG-047).
        if ($hasBreakdown) {
            if (isset($row[$totalKey]) && is_numeric($row[$totalKey]) && (int) $row[$totalKey] !== $sum) {
                $this->warnings[] = "Total \"{$totalKey}\" = {$row[$totalKey]} does not match {$maleKey} + {$femaleKey} = {$sum}; {$sum} was saved.";
            }

            return $sum;
        }

        return isset($row[$totalKey]) && is_numeric($row[$totalKey]) ? (int) $row[$totalKey] : 0;
    }

    /** Numeric value or null; non-numeric text is reported, not stored (BUG-053). */
    protected function numberOrWarn(mixed $value, string $label, int $excelRow): ?string
    {
        $text = $this->text($value);
        if ($text === null) {
            return null;
        }
        if (is_numeric($text)) {
            return (string) (int) $text;
        }
        $this->warnings[] = "Row {$excelRow}: {$label} \"{$text}\" is not a number — left empty.";

        return null;
    }

    /**
     * Save Beneficiaries & Impact data to nationality_project table (one row per project).
     */
    protected function saveNationalityImpact(Project $project, array $row): void
    {

        $existing = DB::table('nationality_project')->where('project_id', $project->id)->get(['id', 'nationality_code']);

        if ($existing->count() > 1) {
            // Several nationalities entered by hand in the form — don't guess which one the sheet means.
            $this->warnings[] = "Project ID {$project->id}: has {$existing->count()} nationality rows — impact numbers from the sheet were not applied.";

            return;
        }

        // Keep the nationality already chosen in the form; otherwise use the project country ("GL" = Global).
        $nationalityCode = $existing->first()->nationality_code ?? ($project->country ?: 'GL');

        $int = fn(string $key) => isset($row[$key]) && $row[$key] !== '' && is_numeric($row[$key]) ? (int) $row[$key] : null;

        // Food Parcel: only touched when the sheet has the column and the cell holds a number,
// so importing an older sheet never wipes a value entered in the form.
        $foodParcelKey = collect(['food_parcel', 'food_parcels', 'parcel', 'parcels'])
            ->first(fn(string $k) => array_key_exists($k, $row));
        $foodParcel = $foodParcelKey !== null ? $int($foodParcelKey) : null;

        DB::table('nationality_project')->updateOrInsert(
            ['project_id' => $project->id, 'nationality_code' => $nationalityCode],
            [
                'families_households' => (int) ($row['total_families_households_hh'] ?? 0),
                'individuals' => (int) ($row['total_individuals'] ?? 0),

                'boys' => $int('boy'),
                'girls' => $int('girl'),
                'total_children' => $this->resolveExcelTotal($row, 'total_children', 'boy', 'girl'),

                'adult_male' => $int('adult_male'),
                'adult_female' => $int('adult_female'),
                'total_adults' => $this->resolveExcelTotal($row, 'total_adults', 'adult_male', 'adult_female'),

                'elderly_male' => $int('eldery_male'),
                'elderly_female' => $int('eldery_female'),
                'total_elderly' => $this->resolveExcelTotal($row, 'total_elders', 'eldery_male', 'eldery_female'),

                'disabled_male' => $int('pwsn_male'),
                'disabled_female' => $int('pwsn_female'),
                'total_disabled' => $this->resolveExcelTotal($row, 'total_pwsn', 'pwsn_male', 'pwsn_female'),

                'mothers_and_newborns' => (int) ($row['mom_newborn'] ?? 0),
                'shelter_displaced' => (int) ($row['idps_refugees'] ?? 0),
                'orphans' => (float) ($row['orphans'] ?? 0),
                'animals' => (int) ($row['animals'] ?? 0),
                'shelter' => (float) ($row['shelter'] ?? 0),
                'wells' => (float) ($row['water_well'] ?? 0),
                'water_truck' => (int) ($row['water_truck'] ?? 0),
                'water_bottles' => (int) ($row['bottel'] ?? 0),
                'liters' => (float) ($row['liter'] ?? 0),
                'meat_protein' => (float) ($row['meat_portion_250_grams_each'] ?? 0),
                'calories' => (float) ($row['cal'] ?? 0),
                'meals' => (float) ($row['meals'] ?? 0),
                'consultations' => (int) ($row['consulation'] ?? 0),
                'surgeries' => (int) ($row['surgery'] ?? 0),
                'trainees' => (int) ($row['trainee'] ?? 0),
                'masjid' => (float) ($row['mousqe'] ?? 0),
                'updated_at' => now(),
            ]
            + ($foodParcel !== null ? ['food_parcel' => $foodParcel] : [])
            + ($existing->isEmpty() ? ['created_at' => now()] : [])
        );

        // Keep the project-level totals that reports read in sync (BUG-008).
        $project->syncImpactTotalsFromNationalities();
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers for data cleaning
    |--------------------------------------------------------------------------
    */

    protected function text(mixed $value): ?string
    {
        if ($value === null || is_bool($value)) {
            return null;
        }

        if (is_float($value) && floor($value) === $value) {
            $value = (int) $value;
        }

        $value = trim(str_replace("\xC2\xA0", ' ', (string) $value));

        return $value === '' ? null : $value;
    }

    protected function status(?string $raw, int $excelRow, bool $hasSubPhase = false): ?ProjectStatus
    {
        if ($raw === null) {
            return null;
        }

        $key = trim(preg_replace('/[^a-z]+/', ' ', Str::lower($raw)));

        if (in_array($key, ['hold blocked', 'hold', 'blocked', 'on hold', 'hold and blocked'], true)
            && $raw !== 'hold_blocked') {
            throw new RuntimeException("Phase \"{$raw}\" is ambiguous. Enter the current project phase.");
        }

        $status = match ($key) {
            'draft' => ProjectStatus::Draft,
            'pre approval', 'preapproval', 'pending' => ProjectStatus::PreApproval,
            'planned', 'planning' => ProjectStatus::Planned,
            'ongoing', 'on going', 'active', 'in progress' => ProjectStatus::Ongoing,
            'closed' => ProjectStatus::Closed,
            'completed', 'complete', 'done' => ProjectStatus::Completed,
            'archived', 'archive' => ProjectStatus::Archived,
            'post handover follow up', 'hold blocked' => ProjectStatus::PostHandoverFollowUp,
            default => null,
        };

        if (!$status) {
            if ($hasSubPhase) {
                throw new RuntimeException("Phase \"{$raw}\" is not recognised. Enter a valid phase for the supplied sub-phase.");
            }

            $this->warnings[] = "Row {$excelRow}: status \"{$raw}\" not recognised — left empty.";
        }

        return $status;
    }

    protected function applyProgress(array &$data, ?Project $project): void
    {
        $phase = $data['status'] ?? ($project ? $project->status : ProjectStatus::PreApproval);
        $subPhase = $data['sub_phase'];
        unset($data['sub_phase']);

        if ($subPhase !== null) {
            $key = fn (string $value): string => trim(preg_replace('/[^a-z]+/', ' ', Str::lower($value)));
            foreach (ProjectSubPhase::optionsFor($phase) as $value => $label) {
                if (in_array($key($subPhase), [$key($value), $key($label)], true)) {
                    $data['sub_phase'] = $value;

                    return;
                }
            }

            throw new RuntimeException("Sub-phase \"{$subPhase}\" does not belong to the selected phase.");
        }

        if (($project && $phase === $project->status) || $phase === ProjectStatus::Draft) {
            return;
        }

        $data['sub_phase'] = !$project && $phase === ProjectStatus::PreApproval
            ? ProjectSubPhase::RegistrationIntake->value
            : ProjectSubPhase::onlyOption($phase);

        if ($data['sub_phase'] === null) {
            throw new RuntimeException('Enter a sub-phase for the selected phase.');
        }
    }

    protected function countryCode(?string $name, int $excelRow): ?string
    {
        if ($name === null) {
            return null;
        }

        $countries = CountryHelper::country();
        $key = Str::lower($name);

        if (in_array($key, ['global', 'worldwide', 'international'], true)) {
            return 'GL';
        }

        $byName = array_change_key_case(array_flip($countries), CASE_LOWER);
        if (isset($byName[$key])) {
            return $byName[$key];
        }

        if (strlen($name) === 2 && isset($countries[strtoupper($name)])) {
            return strtoupper($name);
        }

        // Common spellings that differ from the country package
        $aliases = [
            'turkey' => 'TR',
            'türkiye' => 'TR',
            'turkiye' => 'TR',
            'syria' => 'SY',
            'palestine' => 'PS',
            'gaza' => 'PS',
            'west bank' => 'PS',
            'usa' => 'US',
            'united states' => 'US',
            'uk' => 'GB',
            'united kingdom' => 'GB',
            'drc' => 'CD',
            'congo' => 'CG',
            'ivory coast' => 'CI',
            "cote d'ivoire" => 'CI',
            'turkey-syria' => 'TS',
            'turkey - syria' => 'TS',
            'turkiye-syria' => 'TS',
            'turkiye/syria' => 'TS',
            'turkey/syria' => 'TS',
            'kyrgyz republic' => 'KG',
            'kyrgyzstan' => 'KG',
        ];

        if (isset($aliases[$key])) {
            return $aliases[$key];
        }

        $this->warnings[] = "Row {$excelRow}: country \"{$name}\" not recognised — left empty.";

        return null;
    }

    /**
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $model
     */
    protected function categoryId(string $model, ?string $name, ?int $parentId): ?int
    {
        if ($name === null) {
            return null;
        }

        $candidates = $this->lookup($model, $parentId === null ? 'root' : $parentId, fn() => $model::query()
            ->when($parentId, fn($q) => $q->where('main_category_id', $parentId), fn($q) => $q->whereNull('main_category_id'))
            ->pluck('name', 'id')
            ->all());

        $id = self::matchName($candidates, $name);
        if (
            $id && self::titleKey($candidates[$id] ?? '') !== self::titleKey($name)
            && !in_array(self::titleKey($candidates[$id] ?? ''), array_map(fn($p) => self::titleKey(trim($p)), explode(',', $name)), true)
        ) {
            $this->fuzzyMatches[] = [$name, $candidates[$id]];
        }


        return $id;
    }

    /** @var array<int, array{0: string, 1: string}> fuzzy matches in the current row */
    protected array $fuzzyMatches = [];

    /** Small per-import cache so 500 rows don't run the same lookup query 500 times. */
    protected array $lookupCache = [];

    protected function lookup(string $model, string|int $scope, \Closure $load): array
    {
        return $this->lookupCache[$model . '|' . $scope] ??= $load();
    }

    /**
     * Find the id whose name matches $raw, tolerating what people type in Excel:
     * case, extra spaces and punctuation ("Islamic  donations" = "Islamic Donations"),
     * small typos ("HYGENE" = "Hygiene", "Masajed Building & Renovatingtr"),
     * and "A, B" cells where one part is the real name ("Water Well, Sadaqa Jareiah").
     *
     * @param  array<int, string>  $candidates  id => name
     */
    public static function matchName(array $candidates, string $raw, float $minSimilarity = 85.0): ?int
    {
        $keys = [];
        foreach ($candidates as $id => $name) {
            $keys[$id] = self::titleKey($name);
        }

        $attempts = array_unique(array_filter(array_merge([$raw], array_map('trim', explode(',', $raw)))));

        foreach ($attempts as $attempt) {
            $key = self::titleKey($attempt);
            if ($key !== '' && ($id = array_search($key, $keys, true)) !== false) {
                return $id;
            }
        }

        $best = null;
        $bestScore = 0.0;
        foreach ($attempts as $attempt) {
            $key = self::titleKey($attempt);
            if (strlen($key) < 4) {
                continue;
            }
            foreach ($keys as $id => $candidateKey) {
                similar_text($key, $candidateKey, $percent);
                if ($percent > $bestScore) {
                    [$best, $bestScore] = [$id, $percent];
                }
            }
        }

        return $bestScore >= $minSimilarity ? $best : null;
    }

    private function transformDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            if (is_numeric($value)) {
                return Date::excelToDateTimeObject((float) $value)->format('Y-m-d');
            }

            $value = trim((string) $value);

            // DD/MM/YYYY is the office format; Carbon::parse would read 05/02 as May 2nd.
            foreach (['d/m/Y', 'd-m-Y', 'd.m.Y', 'Y-m-d'] as $format) {
                $date = \DateTime::createFromFormat('!' . $format, $value);
                if ($date && $date->format($format) === $value) {
                    return $date->format('Y-m-d');
                }
            }

            return Carbon::parse($value)->format('Y-m-d');
        } catch (Throwable) {
            return null;
        }
    }

    private function transformBoolean(mixed $value): ?bool
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_bool($value)) {
            return $value;
        }

        return in_array(Str::lower(trim((string) $value)), ['1', 'true', 'yes', 'y', 'done', 'received', 'completed', 'submitted'], true);
    }

    private function transformNumeric(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return (float) $value;
        }

        $clean = preg_replace('/[^\d.]/', '', (string) $value);

        return $clean === '' || !is_numeric($clean) ? null : (float) $clean;
    }

    private function normalizeOffice(?string $office): ?string
    {
        if (!$office) {
            return null;
        }
        $office = Str::lower($office);

        return match (true) {
            str_contains($office, 'head') => 'Head_office',
            str_contains($office, 'hub') || str_contains($office, 'international') => 'hub_lnternational',
            str_contains($office, 'turkey') => 'Turkey_office',
            str_contains($office, 'kenya') => 'Kenya_office',
            str_contains($office, 'somalia') => 'Somalia_office',
            str_contains($office, 'pakistan') => 'Pakistan_office',
            str_contains($office, 'jordan') => 'Jordan_office',
            str_contains($office, 'lebanon') => 'Lebanon_office',
            str_contains($office, 'palestine') => 'palestine_office',
            default => null,
        };
    }

    private function normalizeRegion(?string $region): ?string
    {
        if (!$region) {
            return null;
        }
        $region = Str::lower($region);

        return match (true) {
            str_contains($region, 'north africa') => 'north_africa',
            str_contains($region, 'east africa') || str_contains($region, 'eastern africa') => 'east_africa',
            str_contains($region, 'central africa') => 'central_africa',
            str_contains($region, 'south africa') => 'south_africa',
            str_contains($region, 'west africa') => 'west_africa',
            str_contains($region, 'middle east') => 'middle_east',
            str_contains($region, 'south asia') => 'south_asia',
            str_contains($region, 'central asia') => 'central_asia',
            str_contains($region, 'europe') => 'europe',
            str_contains($region, 'north america') => 'north_america',
            str_contains($region, 'southeast asia') || str_contains($region, 'south east asia') => 'southeast_asia',
            str_contains($region, 'east asia') => 'east_asia',
            str_contains($region, 'south america') => 'south_america',
            str_contains($region, 'oceania') => 'oceania',
            default => null,
        };
    }

    protected function syncGoals(Project $project, mixed $rawGoals, int $excelRow): void
    {
        $ids = $this->idsByName(Goal::class, $rawGoals, 'goal', $excelRow);

        if ($ids !== null) {
            $project->goals()->sync($ids);
        }
    }

    protected function syncBeneficiaryTypes(Project $project, mixed $rawTypes, int $excelRow): void
    {
        $ids = $this->idsByName(BeneficiaryType::class, $rawTypes, 'beneficiary type', $excelRow);

        if ($ids !== null) {
            $project->beneficiaryTypes()->sync($ids);
        }
    }

    /**
     * Comma-separated names → ids (case-insensitive). null = cell empty, leave relation as is.
     *
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $model
     */
    protected function idsByName(string $model, mixed $raw, string $label, int $excelRow): ?array
    {
        $raw = $this->text($raw);
        if ($raw === null) {
            return null;
        }

        $candidates = $this->lookup($model, 'all', fn() => $model::query()->pluck('name', 'id')->all());

        // Short forms used in the programs sheet
        $aliases = [
            'indvduals' => 'Individuals',
            'individual' => 'Individuals',
            'indviduals' => 'Individuals',
            'houshold' => 'Household',
            'households' => 'Household',
            'hh' => 'Household',
            'dispp' => 'Displaced',
            'displaced' => 'Displaced',
            'idps' => 'Displaced',
            'refugees' => 'Displaced',
            'eldery' => 'Elderly',
            'elders' => 'Elderly',
            'momnewborn' => 'Mom & Newborn',
            'momandnewborn' => 'Mom & Newborn',
            'children' => 'Child',
            'kids' => 'Child',
        ];

        $ids = [];
        $missing = [];
        foreach (array_filter(array_map('trim', explode(',', $raw))) as $name) {
            $name = $aliases[self::titleKey($name)] ?? $name;
            $id = self::matchName($candidates, $name);
            $id ? $ids[] = $id : $missing[] = $name;
        }

        if ($missing) {
            $this->warnings[] = "Row {$excelRow}: {$label}(s) not found — " . implode(', ', $missing) . '.';
        }

        return array_values(array_unique($ids));
    }

    protected function friendlyError(Throwable $e): string
    {
        if ($e instanceof \Illuminate\Database\QueryException) {
            return 'Database rejected the row: ' . Str::limit($e->errorInfo[2] ?? $e->getMessage(), 200);
        }

        return $e->getMessage();
    }

    public function summary(): string
    {
        $parts = ["{$this->created} created", "{$this->updated} updated"];

        if ($this->errors) {
            $parts[] = count($this->errors) . ' failed';
        }

        return implode(', ', $parts) . '.';
    }

    // Objection changes are notified after the whole import so that multiple changes to the same project are only notified once.
    /** true / false / null (blank = leave as is). */
    protected function objectionFlag(mixed $value, int $excelRow): ?bool
    {
        $text = $this->text($value);
        if ($text === null) {
            return null;
        }

        $key = trim(preg_replace('/[^a-z]+/', ' ', Str::lower($text)));

        return match ($key) {
            'objection', 'objections', 'objected', 'yes', 'y', 'true' => true,
            'no objection', 'no objections', 'none', 'no', 'n', 'false' => false,
            default => (function () use ($text, $excelRow) {
                    $this->warnings[] = "Row {$excelRow}: Objection \"{$text}\" not recognised — left unchanged.";

                    return null;
                })(),
        };
    }

    /** Pulls the objection fields out of $data so they are handled separately. */
    protected function extractObjection(array &$data, int $excelRow): ?array
    {
        $flag = $data['objection'] ?? null;
        $reason = $data['objection_reason'] ?? null;
        unset($data['objection'], $data['objection_reason']);

        if ($flag === null && $reason === null) {
            return null;
        }

        if (!(auth()->user()?->can('Update:ProjectObjection') ?? false)) {
            $this->warnings[] = "Row {$excelRow}: objection columns ignored — you do not have permission to change objections.";

            return null;
        }

        if ($flag === null) {
            $this->warnings[] = "Row {$excelRow}: Objection Reason ignored because the Objection column is empty.";

            return null;
        }

        return ['flag' => $flag, 'reason' => $reason];
    }

    protected function applyObjection(array &$data, ?array $objection, ?Project $existing): void
    {
        if ($objection === null) {
            return;
        }

        if ($objection['flag'] === false) {
            $data['objection'] = false;
            $data['objection_reason'] = null;

            return;
        }

        $reason = $objection['reason'] ?? $existing?->objection_reason;

        if (blank($reason)) {
            throw new RuntimeException('Objection is set but Objection Reason is empty.');
        }

        $data['objection'] = true;
        $data['objection_reason'] = Str::limit($reason, 2000, '');
    }

    protected function trackObjection(Project $project, ?array $objection): void
    {
        if ($objection === null) {
            return;
        }

        if ($project->wasRecentlyCreated || $project->wasChanged(['objection', 'objection_reason'])) {
            $this->objectionChanges[] = $project->title ?: ('Project #' . $project->id);
        }
    }

    protected function notifyObjectionChanges(): void
    {
        if ($this->objectionChanges === []) {
            return;
        }

        $actor = auth()->user();
        $count = count($this->objectionChanges);

        $recipients = User::query()
            ->whereHas('roles', fn($q) => $q->where('name', 'super_admin'))
            ->when($actor, fn($q) => $q->where('id', '!=', $actor->id))
            ->get();

        if ($recipients->isEmpty()) {
            return;
        }

        Notification::make()
            ->title('Objections updated by import')
            ->body(($actor?->name ?? 'A user') . " updated the objection on {$count} project(s): "
                . Str::limit(implode(', ', array_slice($this->objectionChanges, 0, 5)), 150))
            ->icon('heroicon-o-exclamation-triangle')
            ->warning()
            ->sendToDatabase($recipients);
    }
}

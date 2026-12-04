<?php

namespace App\Crs\Imports;

use App\Crs\Enums\ProjectStatus;
use App\Crs\Enums\ProjectSubPhase;
use App\Crs\Actions\Projects\GenerateNextProjectSerialNo;
use App\Crs\Exports\ProjectExportColumns;
use App\Crs\Exports\ProjectExportRows;
use App\Crs\Models\Project;
use App\Crs\Services\DashboardMetricsService;
use App\Crs\Support\ProjectSerialNo;
use App\Crs\Helpers\CountryHelper;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Shared\StringHelper;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use ZipArchive;

class ProgramBulkEdit
{
    public const MARKER = 'Projects bulk edit v2';
    private const MIN_VALIDATION_ROWS = 1000;

    private const LEGACY_HEADINGS = [
        'Program Code' => 'Project Code',
        'Program ID' => 'Project ID',
        'Program Name' => 'Project Name',
        'Program/ Project Title' => 'Project Title',
        'Program Type' => 'Donation Type',
        'Program Description' => 'Project Description',
        'Program Duration' => 'Project Duration',
        'Program For' => 'Project For',
    ];

    private const FIELDS = [
        'sub_code' => 'Submittable Code',
        'title' => 'Project Title',
        'start_date' => 'Start Date',
        'end_date' => 'End Date',
        'description' => 'Description',
        'status' => 'Phase',
        'sub_phase' => 'Sub-phase',
        'why_pendding' => 'Progress Notes',
        'donor_cost' => 'Donor Cost',
        'award_amount' => 'Total Grant',
        'cost_per_unit' => 'Cost per unit',
        'notes' => 'Notes',
    ];

    private const DATES = ['start_date', 'end_date', 'interim_report_due_date', 'completion_report_due_date'];
    private const AMOUNTS = ['award_amount', 'donor_cost', 'cost_per_unit', 'valuation', 'distribution_cost'];
    private const CHOICES = ProgramWorkbookChoices::FIELDS + ProgramWorkbookChoices::BOOLEAN_FIELDS;
    private const PREVIOUS_FIELDS = self::FIELDS + ProgramWorkbookChoices::FIELDS + ['objection_reason' => 'Objection Reason'];
    private const EDITABLE = self::PREVIOUS_FIELDS + ProgramWorkbookChoices::BOOLEAN_FIELDS + ProgramWorkbookImpact::FIELDS + [
        'expected_households' => 'Expected Households',
        'expected_individuals' => 'Expected Individuals',
        'interim_report_due_date' => 'Interim Report Due Date',
        'completion_report_due_date' => 'Completion Report Due Date',
        'donner_name' => 'Donor Name',
        'destination' => 'Destination',
        'container_order_num' => 'Container Order No.',
        'donation_description' => 'Project Description',
        'shipping' => 'Shipping',
        'handling' => 'Handling',
        'tracking_number' => 'Tracking Number',
        'valuation' => 'Valuation',
        'distribution_cost' => 'Distribution Cost',
        'bill_of_lading' => 'Bill Of Lading',
        'tracking_link' => 'Tracking Link',
        'valuation_link' => 'Valuation Link',
        'delivery_confirmation' => 'Delivery Confirmation',
        'documents_link' => 'Documents Link',
        'media_link' => 'Media Link',
        'air_link' => 'Media Air Link',
        'program_report_link' => 'Project Impact Link',
    ];

    // Review labels follow the New Program form. Workbook headings and legacy aliases are defined separately.
    private const FORM_LABELS = [
        'title' => 'Project Title',
        'expected_households' => 'Households',
        'expected_individuals' => 'Individuals',
        'proposal' => 'Proposal.',
        'objection' => 'Compliance Objection',
        'objection_reason' => 'Reason for objection',
        'why_pendding' => 'Progress notes',
        'tracking_number' => 'Tracking number',
        'distribution_cost' => 'Distribution cost',
        'bill_of_lading' => 'Bill of lading',
        'tracking_link' => 'Tracking link',
        'valuation_link' => 'Valuation URL',
        'delivery_confirmation' => 'Delivery confirmation',
        'donor_cost' => 'Donor cost',
        'award_amount' => 'Award Amount',
        'category_id' => 'Sector',
        'sub_category_id' => 'Sub_Sector',
        'child_category_id' => 'Child_Sector',
        'project_type' => 'Project Type',
        'donation_category_id' => 'Project Classification',
        'donation_sub_category_id' => 'Project Sub_Sector',
        'donation_child_category_id' => 'Project Child_Sector',
        'beneficiaryTypes' => 'Beneficiary types',
        'water_truck' => 'Water truck',
        'water_bottles' => 'Water bottles',
    ];

    private const FORM_CONTEXTS = [
        'donate_type' => 'Project Basic Information',
        'project_type' => 'Classification',
        'expected_households' => 'Expected Impact',
        'expected_individuals' => 'Expected Impact',
    ];
    private const URLS = [
        'bill_of_lading',
        'tracking_link',
        'valuation_link',
        'delivery_confirmation',
        'documents_link',
        'media_link',
        'air_link',
        'program_report_link'
    ];
    private const LENGTHS = [
        'sub_code' => 100,
        'objection_reason' => 2000,
        'donner_name' => 200,
        'destination' => 300,
        'shipping' => 300,
        'handling' => 300,
        'tracking_number' => 100,
        'bill_of_lading' => 255,
        'tracking_link' => 500,
        'valuation_link' => 255,
        'delivery_confirmation' => 255,
        'documents_link' => 255,
        'media_link' => 255,
        'air_link' => 255,
    ];

    public function write(Builder $query, string $destination, bool $template = false): void
    {
        $this->withWorkbookMemoryLimit(fn () => $this->writeWorkbook($query, $destination, new ProgramWorkbookChoices, $template));
    }

    private function withWorkbookMemoryLimit(Closure $write): void
    {
        $memoryLimit = ini_get('memory_limit');
        if ($memoryLimit !== false && ini_parse_quantity($memoryLimit) >= 0 && ini_parse_quantity($memoryLimit) < 512 * 1024 * 1024) {
            ini_set('memory_limit', '512M');
        }
        try {
            $write();
        } finally {
            if ($memoryLimit !== false) {
                ini_set('memory_limit', $memoryLimit);
            }
        }
    }

    public function writeTemplate(string $destination): void
    {
        $choices = new ProgramWorkbookChoices;
        $cache = Cache::store(config('cache.default') === 'array' ? 'array' : 'file');
        $key = 'project-import-template:v1:' . $choices->cacheScope();
        // Rebuild on dropdown or workbook changes without expiring a still-current template.
        $revision = hash('sha256', serialize([
            $choices->templateRevision(),
            hash_file('sha256', __FILE__),
            hash_file('sha256', app_path('Crs/Exports/ProjectExportColumns.php')),
            hash_file('sha256', __DIR__ . '/ProgramWorkbookChoices.php'),
            hash_file('sha256', __DIR__ . '/ProgramWorkbookSelections.php'),
            hash_file('sha256', __DIR__ . '/ProgramWorkbookImpact.php'),
        ]));

        $template = $cache->get($key);
        if (($template['revision'] ?? null) !== $revision) {
            $template = $cache->lock($key . ':build', 90)->block(45, function () use ($cache, $choices, $key, $revision): array {
                $saved = $cache->get($key);
                if (($saved['revision'] ?? null) === $revision) {
                    return $saved;
                }

                $path = tempnam(sys_get_temp_dir(), 'project-import-template-');
                if ($path === false) {
                    throw new RuntimeException('Could not create the import template.');
                }

                try {
                    $this->withWorkbookMemoryLimit(fn () => $this->writeWorkbook(null, $path, $choices, template: true));
                    $contents = file_get_contents($path);
                    if ($contents === false || $contents === '') {
                        throw new RuntimeException('Could not read the import template.');
                    }

                    $saved = ['revision' => $revision, 'contents' => $contents];
                    $cache->forever($key, $saved);

                    return $saved;
                } finally {
                    unlink($path);
                }
            });
        }

        if (file_put_contents($destination, $template['contents']) !== strlen($template['contents'])) {
            throw new RuntimeException('Could not write the import template.');
        }
    }

    private function writeWorkbook(?Builder $query, string $destination, ProgramWorkbookChoices $choices, bool $template): void
    {
        $definitions = ProjectExportColumns::all();
        $referenceColumns = array_diff_key($definitions, self::EDITABLE);
        $headings = array_map(fn($column): string => $column->getHeading(), $definitions);
        $lastLetter = Coordinate::stringFromColumnIndex(count($headings) + 1);
        $workbook = new Spreadsheet;
        $sheet = $workbook->getActiveSheet()->setTitle('Projects');
        $sheet->fromArray([
            [$template ? 'Projects import template' : self::MARKER],
            ['Keep existing serial numbers. For new projects, leave Serial No. blank or enter a reference such as NEW-01.'],
            ['Use the same NEW reference on other sheets to link selections to a new project.'],
            ['Upload through Import Excel to review new projects and updates together.'],
            ['Blue columns are editable. Blank cells on existing rows keep their saved values.'],
        ]);
        $sheet->fromArray(['Serial No.', ...array_values($headings)], startCell: 'A6');
        $sheet->freezePane('B7');
        $sheet->getStyle('A6:' . $lastLetter . '6')->getFont()->setBold(true);
        $sheet->getDefaultColumnDimension()->setWidth(24);

        $columnLetters = [];
        $dateStyles = [];
        foreach (array_keys($definitions) as $index => $field) {
            $column = Coordinate::stringFromColumnIndex($index + 2);
            $columnLetters[$field] = $column;
            $sheet->getStyle($column . '6')->getFill()->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setRGB(isset(self::EDITABLE[$field]) ? 'DBEAFE' : 'E5E7EB');
            if (in_array($field, self::DATES, true)) {
                $sheet->getStyle($column . ':' . $column)->getNumberFormat()->setFormatCode('yyyy-mm-dd');
                $sheet->getColumnDimension($column)->setWidth(ProjectExportColumns::REPORT_DUE_DATE_WIDTHS[$field] ?? 18);
                $dateStyles[$field] = true;
            }
        }

        $programs = $query === null
            ? collect()
            : ProjectExportRows::eagerLoad($query, $referenceColumns)->with('nationalityImpactRows')->get();
        $validationEndRow = max(self::MIN_VALIDATION_ROWS, $programs->count()) + 6;
        $mapReferences = ProjectExportRows::mapper($referenceColumns, $programs);
        $lookupXml = $choices->prepare($workbook, $programs->pluck('country')->all());
        foreach ([...array_keys(self::CHOICES), 'status', 'sub_phase'] as $field) {
            $parent = ProgramWorkbookChoices::PARENTS[$field] ?? null;
            $choices->dropdown(
                $sheet,
                $field,
                $columnLetters[$field],
                7,
                $validationEndRow,
                $parent ? '$' . $columnLetters[$parent] . '7' : null
            );
        }
        $selections = new ProgramWorkbookSelections;
        $selections->write($workbook, $choices, $programs, $columnLetters, $validationEndRow);
        $workbook->setActiveSheetIndexByName('Projects');
        $rows = new \XMLWriter;
        $rows->openMemory();
        foreach ($programs as $index => $project) {
            $values = $this->values($project, self::EDITABLE);
            $mapped = $mapReferences($project);
            $row = $index + 7;
            $rows->startElement('row');
            $rows->writeAttribute('r', (string) $row);
            $this->writeCell($rows, 'A' . $row, $project->serial_no);
            foreach ($columnLetters as $field => $column) {
                if (isset(self::EDITABLE[$field])) {
                    $value = $values[$field];
                    if (isset(self::CHOICES[$field]) || in_array($field, ['status', 'sub_phase'], true)) {
                        $parent = ProgramWorkbookChoices::PARENTS[$field] ?? null;
                        $value = $choices->display($field, $value, $parent ? $values[$parent] : null);
                    }
                } else {
                    $value = $mapped[$field] ?? null;
                }
                if ($value !== null) {
                    if (isset($dateStyles[$field])) {
                        $value = Date::PHPToExcel(new \DateTimeImmutable($value));
                    }
                    $this->writeCell($rows, $column . $row, $value, isset($dateStyles[$field]));
                }
            }
            $rows->endElement();
        }

        try {
            $this->writeWorkbookArchive(
                $workbook,
                $lookupXml,
                $rows->outputMemory(),
                $lastLetter . ($programs->count() + 6),
                $columnLetters['start_date'],
                $destination
            );
        } finally {
            $workbook->disconnectWorksheets();
        }
    }

    private function writeCell(\XMLWriter $xml, string $address, mixed $value, bool $date = false): void
    {
        $xml->startElement('c');
        $xml->writeAttribute('r', $address);
        if ($date) {
            $xml->writeAttribute('s', 'date-style');
        }
        if (is_int($value) || is_float($value)) {
            $xml->writeElement('v', (string) $value);
        } else {
            $xml->writeAttribute('t', 'inlineStr');
            $xml->startElement('is');
            $xml->startElement('t');
            $xml->writeAttribute('xml:space', 'preserve');
            $xml->text(StringHelper::controlCharacterPHP2OOXML((string) $value));
            $xml->endElement();
            $xml->endElement();
        }
        $xml->endElement();
    }

    public function preview(string $path): array
    {
        $workbook = IOFactory::createReader('Xlsx')
            ->setReadDataOnly(true)
            ->setReadEmptyCells(false)
            ->setLoadSheetsOnly(['Projects', 'Programs', ...ProgramWorkbookSelections::sheetNames()])
            ->load($path);
        try {
            $sheet = $workbook->getSheetByName('Projects') ?? $workbook->getSheetByName('Programs');
            if ($sheet === null) {
                throw new RuntimeException('Use Download Import Template or Export for editing to prepare the workbook.');
            }
            return $this->previewSheet($sheet);
        } finally {
            $workbook->disconnectWorksheets();
        }
    }

    private function previewSheet(Worksheet $sheet): array
    {
        $lastColumn = $sheet->getHighestDataColumn(6);
        $headings = $sheet->rangeToArray("A6:{$lastColumn}6", calculateFormulas: false, formatData: false)[0];
        $columns = [];
        foreach ($headings as $index => $heading) {
            if (is_string($heading)) {
                $columns[self::LEGACY_HEADINGS[$heading] ?? $heading] = $index;
            }
        }
        $definitions = ProjectExportColumns::all();
        $editableColumns = [];
        $referenceHeadings = [];
        foreach ($definitions as $field => $definition) {
            $label = $definition->getHeading();
            if (isset(self::EDITABLE[$field])) {
                $editableColumns[$field] = $columns[$label] ?? $columns[self::EDITABLE[$field]] ?? null;
            } else {
                $referenceHeadings[] = $label;
            }
        }
        if (
            count($columns) !== count($headings) || !isset($columns['Serial No.'])
            || in_array(null, array_intersect_key($editableColumns, self::FIELDS), true)
        ) {
            throw new RuntimeException('Use Download Import Template or Export for editing and keep the column headings.');
        }
        $changes = [];
        $errors = [];
        $seen = [];
        $selectionReferences = [];
        $idColumn = $columns['Project ID'] ?? $columns['ID'] ?? null;
        $snapshotColumn = $columns['Bulk Edit Workbook'] ?? null;
        $choices = null;
        $impact = new ProgramWorkbookImpact;
        $selectionRows = null;
        $selections = new ProgramWorkbookSelections;
        $lastRow = $sheet->getHighestDataRow();
        for ($number = 7; $number <= $lastRow; $number++) {
            $row = $sheet->rangeToArray("A{$number}:{$lastColumn}{$number}", calculateFormulas: false, formatData: false)[0];
            if (!array_filter($row, fn($value) => filled($value))) {
                continue;
            }
            try {
                $rawSerial = $row[$columns['Serial No.']];
                $newReference = ProgramWorkbookSelections::isNewReference($rawSerial) ? strtoupper(trim($rawSerial)) : null;
                $requestedSerial = $newReference === null ? ProjectSerialNo::normalize($rawSerial) : null;
                $original = $requestedSerial !== null ? $this->readSnapshot($row[$snapshotColumn] ?? null) : null;
                $workbookId = $row[$idColumn] ?? null;
                $requestedId = filled($workbookId) ? $workbookId : ($original['id'] ?? null);
                $project = $this->findWorkbookProject($requestedSerial, $requestedId);
                $sourceReference = $requestedSerial ?? $newReference ?? $original['serial'] ?? 'New row ' . $number;
                $selectionReferences[$sourceReference] = true;

                if (!$project) {
                    $reference = $sourceReference;
                    if (isset($seen[$reference])) {
                        throw new RuntimeException("New project reference {$reference} is repeated.");
                    }
                    $seen[$reference] = true;
                    $choices ??= new ProgramWorkbookChoices;
                    $selectionRows ??= $selections->read($sheet->getParent());
                    foreach ($referenceHeadings as $heading) {
                        if ($original || !isset($columns[$heading]) || blank($row[$columns[$heading]])) {
                            continue;
                        }
                        if ($heading === 'Project Code') {
                            throw new RuntimeException('Leave Project Code blank on new rows. Restore the reference on an existing row.');
                        }
                        if ($newReference !== null) {
                            throw new RuntimeException("Enter {$heading} on its selection sheet using a NEW reference. Leave the gray cell blank.");
                        }
                    }
                    $rowsForProgram = $selectionRows[$reference] ?? [];
                    if ($original && isset($original['serial'])) {
                        $selectionReferences[$original['serial']] = true;
                        $rowsForProgram = $selectionRows[$original['serial']] ?? $rowsForProgram;
                    }
                    $changes[] = $this->previewCreation(
                        $sheet,
                        $row,
                        $number,
                        $reference,
                        $editableColumns,
                        $rowsForProgram,
                        $choices,
                        $selections,
                        $impact,
                        $original,
                    ) + ['requested_serial' => $requestedSerial, 'requested_id' => $requestedId];
                    continue;
                }
                $serial = $project->serial_no;
                $reference = $serial ?? 'Project ID ' . $project->getKey();
                if (isset($seen[$reference])) {
                    throw new RuntimeException("Project {$reference} is repeated.");
                }
                $seen[$reference] = true;
                if ($project->status === ProjectStatus::Draft || Gate::denies('update', $project)) {
                    throw new RuntimeException("Project {$reference} cannot be edited.");
                }
                if ($original && ($original['serial'] ?? null) !== $serial
                    && (string) ($original['id'] ?? '') !== (string) $project->getKey()) {
                    throw new RuntimeException('Serial No. differs from the exported row. Restore the original serial number.');
                }
                $expanded = !$original || ($original['choices'] ?? false) === true;
                $allFields = !$original || ($original['all_fields'] ?? false) === true;
                $fieldSet = $allFields ? self::EDITABLE : ($expanded ? self::PREVIOUS_FIELDS : self::FIELDS);
                $fields = array_intersect_key($editableColumns, $fieldSet);
                if ($expanded) {
                    $choices ??= new ProgramWorkbookChoices;
                    if ($selectionRows === null) {
                        try {
                            $selectionRows = $selections->read($sheet->getParent());
                        } catch (RuntimeException $error) {
                            return ['changes' => [], 'errors' => [$error->getMessage()]];
                        }
                    }
                    if ($original && in_array(null, $fields, true)) {
                        throw new RuntimeException('Keep all editable columns in the workbook.');
                    }
                }
                $sheetReference = $original['serial'] ?? $serial ?? $sourceReference;
                $selectionReferences[$sheetReference] = true;
                $rowsForProgram = $selectionRows[$sheetReference] ?? $selectionRows[$sourceReference] ?? [];
                if ($choices) {
                    $rowsForProgram = $selections->resolveNationalityRows($choices, $project, $rowsForProgram);
                }
                $programCode = $row[$columns['Project Code'] ?? null] ?? null;
                if (!$original && filled($programCode) && $programCode !== '-' && $programCode !== $project->project_code) {
                    throw new RuntimeException('Project Code is read-only. Restore its value or leave it blank.');
                }
                if (isset($original['reference'])) {
                    $referenceValues = [];
                    $referenceColumns = $allFields ? $referenceHeadings : array_map(
                        fn($definition) => $definition->getHeading(),
                        array_diff_key($definitions, $fieldSet),
                    );
                    foreach ($referenceColumns as $heading) {
                        if (!isset($columns[$heading])) {
                            throw new RuntimeException('Keep the original reference columns in the workbook.');
                        }
                        $column = $columns[$heading];
                        $referenceValues[$headings[$column]] = (string) $row[$column];
                    }
                    if (!$this->matchesReference($referenceValues, $original)) {
                        throw new RuntimeException('A gray reference column was changed. Restore its value and use the blue columns for edits.');
                    }
                }
                $before = $this->values($project, $fieldSet);
                $exported = $original['fingerprints'] ?? array_map($this->fingerprint(...), $before);
                $after = $before;
                // Read parent choices before their dependent columns.
                $first = array_flip(['country', 'status', 'category_id', 'sub_category_id', 'donation_category_id', 'donation_sub_category_id']);
                $fields = array_intersect_key($fields, $first) + array_diff_key($fields, $first);
                foreach ($fields as $field => $offset) {
                    if ($offset === null) {
                        continue;
                    }
                    $cell = $sheet->getCell([$offset + 1, $number]);
                    if ($cell->isFormula()) {
                        throw new RuntimeException(self::EDITABLE[$field] . ' must contain a value. Paste the formula result as a value.');
                    }
                    if (filled($row[$offset])) {
                        $value = $row[$offset];
                        if (in_array($field, self::DATES, true) && is_numeric($value)) {
                            $value = Date::excelToDateTimeObject((float) $value)->format('Y-m-d');
                        }
                        $parent = ProgramWorkbookChoices::PARENTS[$field] ?? null;
                        $isChoice = $expanded && (isset(self::CHOICES[$field]) || in_array($field, ['status', 'sub_phase'], true));
                        $unchangedDisplay = $isChoice && $this->fingerprint($before[$field]) === $exported[$field]
                            && $value === $choices->display($field, $before[$field], $parent ? $before[$parent] : null);
                        $valueFingerprint = $this->fingerprint($value);
                        if (
                            $valueFingerprint === $exported[$field] || $unchangedDisplay
                            || $valueFingerprint === ($original['displayed'][$field] ?? null)
                        ) {
                            continue;
                        }
                        $value = $isChoice
                            ? $choices->parse($field, trim((string) $value), $parent ? $after[$parent] : null)
                            : $this->normalize($field, $value);
                        if ($this->fingerprint($value) === $exported[$field]) {
                            continue;
                        }
                        if ($this->fingerprint($before[$field]) !== $exported[$field] && $value !== $before[$field]) {
                            throw new RuntimeException(self::EDITABLE[$field] . ' changed after export. Download a fresh workbook.');
                        }
                        $after[$field] = $value;
                    }
                }
                if ($expanded) {
                    foreach (ProgramWorkbookChoices::PARENTS as $field => $parent) {
                        if (
                            $field !== 'sub_phase' && isset(self::EDITABLE[$field]) && $after[$field] !== null
                            && ($before[$field] !== $after[$field] || $before[$parent] !== $after[$parent])
                            && !array_key_exists($after[$field], $choices->options($field, $after[$parent]))
                        ) {
                            throw new RuntimeException(self::EDITABLE[$field] . ' does not belong to the selected ' . self::EDITABLE[$parent] . '.');
                        }
                    }
                    if ($after['objection'] !== $before['objection'] || $after['objection_reason'] !== $before['objection_reason']) {
                        if ($after['objection'] === '1' && blank($after['objection_reason'])) {
                            throw new RuntimeException('Enter an Objection Reason when selecting Objection.');
                        }
                        if ($after['objection'] === '0') {
                            $after['objection_reason'] = null;
                        }
                    }
                }

                if ($after['status'] !== $before['status'] && $after['sub_phase'] === $before['sub_phase']) {
                    $after['sub_phase'] = ProjectSubPhase::onlyOption($after['status']);
                }
                if ($after['status'] !== $before['status'] || $after['sub_phase'] !== $before['sub_phase']) {
                    $options = ProjectSubPhase::optionsFor($after['status']);
                    if (!isset($options[$after['sub_phase'] ?? ''])) {
                        throw new RuntimeException('Choose a sub-phase that belongs to the selected phase.');
                    }
                }
                $changed = array_filter($after, fn($value, $key) => $before[$key] !== $value, ARRAY_FILTER_USE_BOTH);
                $impactPlan = $allFields ? $impact->plan(
                    $project,
                    array_intersect_key($changed, ProgramWorkbookImpact::FIELDS),
                    $rowsForProgram['impact_values'] ?? [],
                    $original['impact_rows'] ?? ($original ? [] : $impact->snapshots($project)),
                    $after['country']
                ) : [];
                $selectionChanges = $expanded
                    ? $selections->preview($choices, $project, $rowsForProgram,
                        $original['selections'] ?? ($original ? [] : $selections->current($project)), $before, $after,
                        preserveMissing: !$original)
                    : [];
                if ($changed || $selectionChanges || $impactPlan) {
                    if (
                        array_intersect_key($changed, array_flip(self::DATES))
                        && $after['start_date'] !== null && $after['end_date'] !== null
                        && $after['end_date'] < $after['start_date']
                    ) {
                        throw new RuntimeException('End Date must be on or after Start Date.');
                    }
                    $this->authorizeRestrictedFields($changed + $selectionChanges);
                    if ($impactPlan && !Gate::allows('Edit:GeneralProgramInformation')) {
                        throw new RuntimeException('You do not have permission to edit project impact figures.');
                    }
                    $changes[] = [
                        'serial' => $serial,
                        'id' => $project->getKey(),
                        'before' => $before,
                        'after' => $changed,
                        'expanded' => $expanded,
                        'selections' => $selectionChanges,
                        'impact' => $impactPlan
                    ];
                }
            } catch (RuntimeException $error) {
                if ($error instanceof \Illuminate\Database\QueryException) {
                    throw $error;
                }
                $errors[] = "Row {$number}: {$error->getMessage()}";
            }
        }

        if ($selectionRows !== null && ($unknown = array_diff_key($selectionRows, $selectionReferences))) {
            $errors[] = 'Selection sheets contain serial numbers missing from Projects: ' . implode(', ', array_keys($unknown));
        }

        return compact('changes', 'errors');
    }

    private function previewCreation(
        Worksheet $sheet,
        array $row,
        int $number,
        string $reference,
        array $columns,
        array $selectionRows,
        ProgramWorkbookChoices $choices,
        ProgramWorkbookSelections $selections,
        ProgramWorkbookImpact $impact,
        ?array $original,
    ): array {
        if (Gate::denies('create', Project::class)) {
            throw new RuntimeException('You do not have permission to create projects.');
        }
        if (in_array(null, $columns, true)) {
            throw new RuntimeException('Use the current import template or editing export to add projects.');
        }

        $before = array_fill_keys(array_keys(self::EDITABLE), null);
        $provided = [];
        foreach ($columns as $field => $offset) {
            $value = $row[$offset];
            if (blank($value)) {
                continue;
            }
            if ($sheet->getCell([$offset + 1, $number])->isFormula()) {
                throw new RuntimeException(self::EDITABLE[$field] . ' must contain a value. Paste the formula result as a value.');
            }
            if (
                (!empty($selectionRows['nationality_code']) || !empty($selectionRows['nationality_rows']))
                && isset(ProgramWorkbookImpact::FIELDS[$field])
                && ($original['fingerprints'][$field] ?? null) === $this->fingerprint($this->normalize($field, $value))
            ) {
                continue;
            }
            if (in_array($field, self::DATES, true) && is_numeric($value)) {
                $value = Date::excelToDateTimeObject((float) $value)->format('Y-m-d');
            }
            $parent = ProgramWorkbookChoices::PARENTS[$field] ?? null;
            $provided[$field] = isset(self::CHOICES[$field]) || in_array($field, ['status', 'sub_phase'], true)
                ? $choices->parse($field, trim((string) $value), $parent
                    ? ($provided[$parent] ?? ($parent === 'status' ? ProjectStatus::PreApproval->value : null)) : null)
                : $this->normalize($field, $value);
        }
        if (blank($provided['title'] ?? null) || blank($provided['country'] ?? null)) {
            throw new RuntimeException('Enter a Project Name and Country for the new project.');
        }
        $after = $provided + [
            'sub_code' => 'Non',
            'donate_type' => 'Cash',
            'status' => ProjectStatus::PreApproval->value,
            'region' => CountryHelper::regionFor($provided['country']),
        ] + $before;
        $after['sub_phase'] ??= $after['status'] === ProjectStatus::PreApproval->value
            ? ProjectSubPhase::RegistrationIntake->value : ProjectSubPhase::onlyOption($after['status']);
        if (!isset(ProjectSubPhase::optionsFor($after['status'])[$after['sub_phase'] ?? ''])) {
            throw new RuntimeException('Choose a sub-phase that belongs to the selected phase.');
        }
        if ($after['start_date'] !== null && $after['end_date'] !== null && $after['end_date'] < $after['start_date']) {
            throw new RuntimeException('End Date must be on or after Start Date.');
        }
        if ($after['objection'] === '1' && blank($after['objection_reason'])) {
            throw new RuntimeException('Enter an Objection Reason when selecting Objection.');
        }
        if ($after['objection'] !== '1') {
            $after['objection_reason'] = null;
        }

        $project = new Project;
        foreach (['goals', 'beneficiaryTypes', 'nationalityImpactRows'] as $relation) {
            $project->setRelation($relation, new \Illuminate\Database\Eloquent\Collection);
        }
        foreach ($selectionRows['nationality_code'] ?? [] as $id => $nationality) {
            $selectionRows['new_impact'][] = ['nationality' => $nationality, 'figures' => $selectionRows['impact_values'][$id] ?? []];
        }
        foreach ($selectionRows['nationality_rows'] ?? [] as $nationalityRow) {
            $selectionRows['new_impact'][] = $nationalityRow;
        }
        unset($selectionRows['nationality_code']);
        $selectionChanges = $selections->preview($choices, $project, $selectionRows, [], $before, $after);
        $impactPlan = $impact->planCreation(
            $project,
            array_intersect_key($provided, ProgramWorkbookImpact::FIELDS),
            $selectionRows['new_impact'] ?? [],
            $choices,
            $after['country']
        );
        $this->authorizeRestrictedFields($provided);
        if ($impactPlan && !Gate::allows('Edit:GeneralProgramInformation')) {
            throw new RuntimeException('You do not have permission to add project impact figures.');
        }

        return [
            'serial' => $reference,
            'create' => true,
            'before' => $before,
            'after' => array_filter($after, fn($value) => $value !== null),
            'supplied' => $provided,
            'selections' => $selectionChanges,
            'impact' => $impactPlan
        ];
    }

    private function applyCreation(
        array $change,
        ProgramWorkbookChoices $choices,
        ProgramWorkbookSelections $selections,
        ProgramWorkbookImpact $impact,
        array &$nextSerials
    ): void {
        if (Gate::denies('create', Project::class)) {
            throw new RuntimeException('You do not have permission to create projects.');
        }
        $this->authorizeRestrictedFields($change['supplied']);
        if ($change['impact'] && !Gate::allows('Edit:GeneralProgramInformation')) {
            throw new RuntimeException('You do not have permission to add project impact figures.');
        }
        $after = array_replace($change['before'], $change['after']);
        foreach (self::CHOICES + ['status' => 'Phase', 'sub_phase' => 'Sub-phase'] as $field => $label) {
            $parent = ProgramWorkbookChoices::PARENTS[$field] ?? null;
            if ($after[$field] !== null && !array_key_exists($after[$field], $choices->options($field, $parent ? $after[$parent] : null))) {
                throw new RuntimeException("The {$label} choices changed after preview. Review the workbook again.");
            }
        }
        foreach (array_keys($change['impact']['rows'] ?? []) as $id) {
            if (str_starts_with((string) $id, 'new:') && !array_key_exists(substr($id, 4), $choices->options('nationality_code'))) {
                throw new RuntimeException('A nationality choice changed after preview. Review the workbook again.');
            }
        }
        $data = array_diff_key($change['after'], ProgramWorkbookImpact::FIELDS);
        if (isset($data['partner'])) {
            $data['partner_id'] = $data['partner'];
            unset($data['partner']);
        }
        $year = isset($data['start_date']) ? (int) substr($data['start_date'], 0, 4) : null;
        $year = $year !== null && $year >= ProjectSerialNo::MIN_YEAR && $year <= ProjectSerialNo::MAX_YEAR ? $year : null;
        $year ??= (int) now()->format('Y');
        $nextSerials[$year] ??= ProjectSerialNo::number(app(GenerateNextProjectSerialNo::class)->handle($year));
        $data['serial_no'] = $nextSerials[$year]++ . '.' . $year;
        $project = Project::create($data);
        if (!$project->exists) {
            throw new RuntimeException('A new project could not be saved.');
        }
        $selections->validateChoices($choices, $project, $change['selections'], $change['before'], $after);
        $impact->apply($project, $change['impact']);
        $selections->apply($project, $change['selections']);
    }

    public function apply(array $changes): void
    {
        DB::transaction(function () use ($changes): void {
            foreach ($changes as $change) {
                if (($change['create'] ?? false)
                    && $this->findWorkbookProject($change['requested_serial'] ?? null, $change['requested_id'] ?? null, lock: true)) {
                    throw new RuntimeException("Project {$change['serial']} already exists. Review the workbook again.");
                }
            }

            $choices = null;
            $selections = new ProgramWorkbookSelections;
            $impact = new ProgramWorkbookImpact;
            $nextSerials = [];
            usort($changes, function (array $a, array $b): int {
                $aCreates = $a['create'] ?? false;
                $bCreates = $b['create'] ?? false;

                return $aCreates || $bCreates ? ($aCreates <=> $bCreates) : strcmp((string) $a['serial'], (string) $b['serial']);
            });
            foreach ($changes as $change) {
                if ($change['create'] ?? false) {
                    $choices ??= new ProgramWorkbookChoices;
                    $this->applyCreation($change, $choices, $selections, $impact, $nextSerials);
                    continue;
                }
                $project = $this->findWorkbookProject(null, $change['id'], lock: true);
                if (!$project || $project->status === ProjectStatus::Draft || Gate::denies('update', $project)) {
                    throw new RuntimeException('The project can no longer be edited. Review the workbook again.');
                }
                $this->authorizeRestrictedFields($change['after'] + ($change['selections'] ?? []));
                $fieldSet = array_intersect_key(self::EDITABLE, $change['before']);
                if ($project->serial_no !== $change['serial'] || $this->values($project, $fieldSet) !== $change['before']) {
                    throw new RuntimeException("Project {$change['serial']} changed after the preview. Review the workbook again.");
                }
                if ($change['expanded'] ?? false) {
                    $choices ??= new ProgramWorkbookChoices;
                    $before = $change['before'];
                    $after = array_replace($before, $change['after']);
                    foreach (array_intersect_key(self::CHOICES, $before) + ['status' => 'Phase', 'sub_phase' => 'Sub-phase'] as $field => $label) {
                        $parent = ProgramWorkbookChoices::PARENTS[$field] ?? null;
                        if (
                            $after[$field] !== null && ($before[$field] !== $after[$field] || ($parent && $before[$parent] !== $after[$parent]))
                            && !array_key_exists($after[$field], $choices->options($field, $parent ? $after[$parent] : null))
                        ) {
                            throw new RuntimeException("The {$label} choices changed after preview. Review the workbook again.");
                        }
                    }
                    $selections->validateChoices($choices, $project, $change['selections'], $before, $after);
                }
                $updates = array_diff_key($change['after'], ProgramWorkbookImpact::FIELDS);
                if (array_key_exists('partner', $updates)) {
                    $updates['partner_id'] = $updates['partner'];
                    unset($updates['partner']);
                }
                if ($updates && !$project->update($updates)) {
                    throw new RuntimeException("Project {$change['serial']} could not be updated.");
                }
                if (!empty($change['impact']) && !Gate::allows('Edit:GeneralProgramInformation')) {
                    throw new RuntimeException('You do not have permission to edit project impact figures.');
                }
                $impact->apply($project, $change['impact'] ?? []);
                $selections->apply($project, $change['selections'] ?? []);
            }
        });
        if ($changes) {
            app(DashboardMetricsService::class)->clearCache();
        }
    }

    public function review(array $preview): array
    {
        $choices = $preview['changes'] ? new ProgramWorkbookChoices : null;
        $programs = [];
        foreach ($preview['changes'] as $change) {
            $before = $change['before'];
            $after = array_replace($before, $change['after']);
            $rows = [];
            foreach ($change['after'] as $field => $value) {
                $row = [
                    'field' => self::FORM_LABELS[$field] ?? self::EDITABLE[$field],
                    'current' => $this->reviewValue($choices, $field, $before[$field] ?? null, $before),
                    'new' => $this->reviewValue($choices, $field, $value, $after),
                ];
                if (isset(self::FORM_CONTEXTS[$field])) {
                    $row['context'] = self::FORM_CONTEXTS[$field];
                }
                $rows[] = $row;
            }
            foreach ($change['selections'] ?? [] as $field => $selection) {
                $rows[] = [
                    'field' => self::FORM_LABELS[$field] ?? ProgramWorkbookChoices::MULTIPLE[$field] ?? 'Nationality',
                    'current' => implode(', ', array_map(fn($value) => $this->reviewValue($choices, $field, $value, $before), $selection['before'])) ?: '—',
                    'new' => implode(', ', array_map(fn($value) => $this->reviewValue($choices, $field, $value, $after), $selection['after'])) ?: '—',
                ];
            }
            foreach ($change['impact']['rows'] ?? [] as $id => $figures) {
                $nationality = $change['impact']['nationalities'][$id] ?? $change['impact']['nationality'] ?? null;
                if ($nationality !== null && str_starts_with((string) $id, 'new:')) {
                    $rows[] = [
                        'field' => 'Nationality',
                        'context' => 'Impact',
                        'current' => '—',
                        'new' => $this->reviewValue($choices, 'nationality_code', $nationality, $after),
                    ];
                }
                foreach ($figures as $field => $value) {
                    $previous = $change['impact']['before'][$id][$field] ?? null;
                    if ($previous !== $value) {
                        $rows[] = [
                            'field' => self::FORM_LABELS[$field] ?? ProgramWorkbookImpact::FIELDS[$field],
                            'context' => $nationality ? 'Impact · ' . $this->reviewValue($choices, 'nationality_code', $nationality, $after) : 'Impact',
                            'current' => $previous === null ? '—' : (string) $previous,
                            'new' => (string) $value,
                        ];
                    }
                }
            }
            $programs[] = [
                'serial' => $change['serial'],
                'title' => $before['title'] ?? $after['title'],
                'rows' => $rows,
                'create' => $change['create'] ?? false
            ];
        }

        return ['errors' => $preview['errors'], 'programs' => $programs];
    }

    private function reviewValue(ProgramWorkbookChoices $choices, string $field, mixed $value, array $program): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        if (in_array($field, self::DATES, true)) {
            return \Carbon\CarbonImmutable::parse($value)->format('d/m/Y');
        }
        if (
            isset(self::CHOICES[$field]) || isset(ProgramWorkbookChoices::MULTIPLE[$field])
            || in_array($field, ['status', 'sub_phase', 'nationality_code'], true)
        ) {
            $parent = ProgramWorkbookChoices::PARENTS[$field] ?? null;
            $label = $choices->display($field, (string) $value, $parent ? ($program[$parent] ?? null) : null);
            if (
                ($field === 'partner' || str_ends_with($field, '_id') || in_array($field, ['goals', 'beneficiaryTypes'], true))
                && $label === (string) $value && ctype_digit((string) $value)
            ) {
                return 'Unavailable option';
            }

            return preg_replace('/ \[#\d+\]$/u', '', $label);
        }

        return (string) $value;
    }

    private function fingerprint(mixed $value): string
    {
        return hash('sha256', serialize($value));
    }

    private function referenceFingerprint(array $values): string
    {
        return $this->fingerprint(array_map(fn(string $value): string => str_replace(["\r\n", "\r"], "\n", $value), $values));
    }

    private function matchesReference(array $values, array $original): bool
    {
        $reference = $original['reference'];
        if ($this->referenceFingerprint($values) === $reference || $this->fingerprint($values) === $reference) {
            return true;
        }

        // Older exports signed the original line endings, which Excel can normalize on save.
        $cities = $original['selections']['city_new'] ?? [];
        if ($cities && isset($values['Cities'])) {
            $originalCities = implode(', ', $cities);
            if ($this->referenceFingerprint([$originalCities]) === $this->referenceFingerprint([$values['Cities']])) {
                $values['Cities'] = $originalCities;

                return $this->fingerprint($values) === $reference;
            }
        }

        return false;
    }

    private function readSnapshot(mixed $token): ?array
    {
        if (blank($token)) {
            return null;
        }

        try {
            $snapshot = $this->unpackSnapshot((string) $token);
        } catch (\Illuminate\Contracts\Encryption\DecryptException) {
            throw new RuntimeException('Download a fresh workbook and leave its reference column intact.');
        }
        if (!is_array($snapshot['fingerprints'] ?? null)) {
            throw new RuntimeException('Download a fresh workbook and leave its reference column intact.');
        }

        return $snapshot;
    }

    private function unpackSnapshot(string $token): array
    {
        if (!str_starts_with($token, '2:')) {
            return Crypt::decrypt($token);
        }

        $binary = gzinflate(Crypt::decryptString(substr($token, 2)), 2 * 1024 * 1024);
        $snapshot = $binary === false ? false : unserialize($binary, ['allowed_classes' => false]);
        if (!is_array($snapshot)) {
            throw new \Illuminate\Contracts\Encryption\DecryptException('Could not read the workbook reference.');
        }
        foreach (['fingerprints', 'displayed'] as $field) {
            $snapshot[$field] = array_map(bin2hex(...), $snapshot[$field]);
        }
        $snapshot['reference'] = bin2hex($snapshot['reference']);

        return $snapshot;
    }

    private function writeWorkbookArchive(Spreadsheet $workbook, string $lookupXml, string $rows, string $lastCell, string $dateColumn, string $destination): void
    {
        $path = tempnam(sys_get_temp_dir(), 'program-export-');
        if ($path === false) {
            throw new RuntimeException('Could not create the export workbook.');
        }
        try {
            (new Xlsx($workbook))->save($path);
            $archive = new ZipArchive;
            if ($archive->open($path) !== true) {
                throw new RuntimeException('Could not open the export workbook.');
            }
            $index = $workbook->getIndex($workbook->getSheetByName('Dropdown Lists')) + 1;
            $entry = 'xl/worksheets/sheet' . $index . '.xml';
            // Replace the hidden placeholder with the cached sheet, whose inline strings have no shared-string dependencies.
            $main = 'xl/worksheets/sheet1.xml';
            $mainXml = $archive->getFromName($main);
            $end = is_string($mainXml) ? strpos($mainXml, '</sheetData>') : false;
            if ($end === false) {
                $archive->close();
                throw new RuntimeException('Could not assemble the export workbook.');
            }
            // The writer compacts style indexes while saving the workbook.
            $dateStyle = $workbook->getSheet(0)->getColumnDimension($dateColumn)->getXfIndex();
            $rows = preg_replace('/(<c r="[A-Z]+\d+" s=")date-style(">)/', '${1}' . $dateStyle . '${2}', $rows);
            $mainXml = substr_replace($mainXml, $rows, $end, 0);
            $mainXml = preg_replace('/<dimension ref="[^"]+"\s*\/>/', '<dimension ref="A1:' . $lastCell . '"/>', $mainXml, 1);
            $written = $archive->addFromString($main, $mainXml, ZipArchive::FL_OVERWRITE)
                && $archive->addFromString($entry, $lookupXml, ZipArchive::FL_OVERWRITE);
            if (!$archive->close() || !$written || !copy($path, $destination)) {
                throw new RuntimeException('Could not write the export workbook.');
            }
        } finally {
            unlink($path);
        }
    }

    private function authorizeRestrictedFields(array $changes): void
    {
        if (
            array_intersect_key($changes, array_flip([
                'status',
                'sub_phase',
                'why_pendding',
                ...self::AMOUNTS,
                'expected_households',
                'expected_individuals',
                'donner_name',
                'destination',
                'container_order_num',
                'donation_description',
                'shipping',
                'handling',
                'tracking_number',
                'bill_of_lading',
                'tracking_link',
                'valuation_link',
                'delivery_confirmation'
            ]))
            && !Gate::allows('Edit:GeneralProgramInformation')
        ) {
            throw new RuntimeException('You do not have permission to edit project progress or financial information.');
        }
        if (
            array_intersect_key($changes, ProgramWorkbookChoices::BOOLEAN_FIELDS + array_flip([
                'objection',
                'objection_reason',
                'interim_report_due_date',
                'completion_report_due_date',
            ])) && !Gate::allows('Edit:Compliance')
        ) {
            throw new RuntimeException('You do not have permission to edit compliance objections.');
        }
    }

    private function findWorkbookProject(?string $serial, mixed $id, bool $lock = false): ?Project
    {
        $query = Project::query();
        if ($lock) {
            $query->lockForUpdate();
        }
        if ($serial !== null && ($project = (clone $query)->where('serial_no', $serial)->first())) {
            return $project;
        }

        $id = trim((string) $id);

        return ctype_digit($id) && strlen($id) <= 20 ? $query->find($id) : null;
    }

    private function values(Project $project, array $fields, ?array $impactRows = null): array
    {
        $values = [];
        $impact = array_intersect_key($fields, ProgramWorkbookImpact::FIELDS) ? (new ProgramWorkbookImpact)->values($project, $impactRows) : [];
        foreach ($fields as $field => $label) {
            if (array_key_exists($field, $impact)) {
                $values[$field] = $impact[$field];
                continue;
            }
            $value = $project->{$field === 'partner' ? 'partner_id' : $field};
            $values[$field] = match (true) {
                ($field === 'objection' || isset(ProgramWorkbookChoices::BOOLEAN_FIELDS[$field])) && $value !== null => $value ? '1' : '0',
                $value instanceof \BackedEnum => $value->value,
                $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
                $value === null || $value === '' => null,
                in_array($field, self::AMOUNTS, true) => (float) $value,
                default => (string) $value,
            };
        }

        return $values;
    }

    private function normalize(string $field, mixed $value): string|int|float
    {
        if (isset(ProgramWorkbookImpact::FIELDS[$field])) {
            return (new ProgramWorkbookImpact)->number($field, $value);
        }
        $value = trim((string) $value);
        if (isset(self::LENGTHS[$field]) && mb_strlen($value) > self::LENGTHS[$field]) {
            throw new RuntimeException(self::EDITABLE[$field] . ' is too long.');
        }
        if (
            in_array($field, self::URLS, true) && (!filter_var($value, FILTER_VALIDATE_URL)
                || !in_array(strtolower((string) parse_url($value, PHP_URL_SCHEME)), ['http', 'https'], true))
        ) {
            throw new RuntimeException(self::EDITABLE[$field] . ' must be an HTTP or HTTPS link.');
        }
        if (in_array($field, self::DATES, true)) {
            return $this->date($value);
        }
        if (in_array($field, self::AMOUNTS, true)) {
            return $this->amount($field, $value);
        }

        return match ($field) {
            'status' => $this->phase($value),
            'sub_phase' => $this->subPhase($value),
            'expected_households', 'expected_individuals', 'container_order_num' => $this->nonNegative($field, $value),
            default => $value,
        };
    }

    private function nonNegative(string $field, string $value): string
    {
        if (
            !is_numeric($value) || !is_finite((float) $value) || (float) $value < 0
            || ($field === 'expected_households' && (floor((float) $value) !== (float) $value || (float) $value > 4294967295))
        ) {
            throw new RuntimeException(self::EDITABLE[$field] . ' must be a valid non-negative number.');
        }

        return $value;
    }

    private function phase(string $value): string
    {
        foreach (ProjectStatus::selectableOptions() as $key => $label) {
            if (strcasecmp($key, $value) === 0 || strcasecmp($label, $value) === 0) {
                return $key;
            }
        }

        throw new RuntimeException("Unknown phase: {$value}.");
    }

    private function amount(string $field, string $value): float
    {
        if (
            !is_numeric($value) || !is_finite((float) $value) || (float) $value < 0
            || round((float) $value, 2) !== (float) $value
        ) {
            throw new RuntimeException(self::FIELDS[$field] . ' must be a non-negative number with at most two decimal places.');
        }

        return (float) $value;
    }

    private function subPhase(string $value): string
    {
        foreach (ProjectSubPhase::cases() as $option) {
            if (strcasecmp($option->value, $value) === 0 || strcasecmp($option->getLabel(), $value) === 0) {
                return $option->value;
            }
        }

        throw new RuntimeException("Unknown sub-phase: {$value}.");
    }

    private function date(string $value): string
    {
        foreach (['Y-m-d', 'd/m/Y'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!' . $format, $value);
            if ($date && $date->format($format) === $value) {
                return $date->format('Y-m-d');
            }
        }

        throw new RuntimeException("Invalid date {$value}. Use YYYY-MM-DD or DD/MM/YYYY.");
    }
}

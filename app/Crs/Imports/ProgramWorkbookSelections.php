<?php

namespace App\Crs\Imports;

use App\Crs\Models\Project;
use App\Crs\Support\ProjectSerialNo;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\NamedRange;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use RuntimeException;

class ProgramWorkbookSelections
{
    private const MAX_ROWS = 20000;
    private const SHEETS = ProgramWorkbookChoices::MULTIPLE + ['nationality_code' => 'Nationalities'];
    private const ORIGINAL_NATIONALITY = 'Original nationality';

    public static function sheetNames(): array
    {
        return array_values(self::SHEETS);
    }

    public static function isNewReference(mixed $value): bool
    {
        return is_string($value) && preg_match('/^NEW-[A-Z0-9][A-Z0-9-]{0,29}$/iD', trim($value)) === 1;
    }

    public function current(Project $project): array
    {
        return [
            'city_new' => array_values((array) $project->city_new),
            'donation_child_category_id' => array_map('strval', $project->donationChildCategoryIds()),
            'goals' => array_map('strval', $project->goals->modelKeys()),
            'beneficiaryTypes' => array_map('strval', $project->beneficiaryTypes->modelKeys()),
            'nationality_code' => $project->nationalityImpactRows->pluck('nationality_code', 'id')->all(),
        ];
    }

    public function write(Spreadsheet $workbook, ProgramWorkbookChoices $choices, Collection $programs, array $columns, int $validationEndRow): void
    {
        $main = $workbook->getSheet(0);
        foreach (['serial' => 'A', 'country' => $columns['country'], 'donation_sub_category_id' => $columns['donation_sub_category_id']] as $field => $column) {
            $workbook->addNamedRange(new NamedRange('program_rows_' . $field, $main, sprintf('$%s$7:$%s$%d', $column, $column, $validationEndRow)));
        }
        $sheets = [];
        $nextRow = [];
        foreach (self::SHEETS as $field => $name) {
            $sheet = $workbook->createSheet()->setTitle($name);
            $sheet->setCellValue('A1', $field === 'nationality_code'
                ? 'Keep Original nationality as exported. Use Nationalities to select a new value. Leave Original nationality blank for new projects.'
                : 'Enter one selection per row. To clear all selections, leave one row with the Serial No. and a blank selection.');
            $sheet->fromArray(['Serial No.', $name], startCell: 'A3');
            $sheet->freezePane('B4');
            $sheet->getColumnDimension('A')->setWidth(18);
            $sheet->getStyle('A:A')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
            $sheet->getColumnDimension('B')->setWidth(46);
            if ($field === 'nationality_code') {
                $sheet->setCellValue('C3', self::ORIGINAL_NATIONALITY);
                $sheet->getColumnDimension('C')->setWidth(27);
                $sheet->fromArray(array_values(ProgramWorkbookImpact::rowFields()), startCell: 'D3');
                $last = Coordinate::stringFromColumnIndex(count(ProgramWorkbookImpact::rowFields()) + 3);
                $sheet->getStyle('D3:' . $last . '3')->getFont()->setBold(true);
            }
            $sheet->getStyle('A3:B3')->getFont()->setBold(true);
            $sheets[$field] = $sheet;
            $nextRow[$field] = 4;
        }

        $impact = new ProgramWorkbookImpact;
        foreach ($programs as $project) {
            $figures = $impact->snapshots($project);
            foreach ($this->current($project) as $field => $values) {
                $parent = match ($field) {
                    'city_new' => $project->country,
                    'donation_child_category_id' => $project->donation_sub_category_id,
                    default => null,
                };
                foreach ($values as $id => $value) {
                    $row = $nextRow[$field]++;
                    if ($row > self::MAX_ROWS + 3) {
                        throw new RuntimeException('Filter to fewer projects to export their selections.');
                    }
                    $sheet = $sheets[$field];
                    $sheet->setCellValueExplicit("A{$row}", $project->serial_no, DataType::TYPE_STRING);
                    $sheet->setCellValueExplicit("B{$row}", $choices->display($field, (string) $value, $parent === null ? null : (string) $parent), DataType::TYPE_STRING);
                    if ($field === 'nationality_code') {
                        $sheet->setCellValueExplicit("C{$row}", $choices->display($field, (string) $value), DataType::TYPE_STRING);
                        foreach (array_values($figures[$id]) as $offset => $number) {
                            if ($number !== null) {
                                $sheet->setCellValueExplicit([$offset + 4, $row], $number, DataType::TYPE_NUMERIC);
                            }
                        }
                    }
                }
            }
        }

        foreach ($sheets as $field => $sheet) {
            $parent = ProgramWorkbookChoices::PARENTS[$field] ?? null;
            $parentCell = null;
            if ($parent) {
                $parentCell = 'INDEX(program_rows_' . $parent . ',MATCH($A4,program_rows_serial,0))';
            }
            $choices->dropdown($sheet, $field, 'B', 4, self::MAX_ROWS + 3, $parentCell);
        }
    }

    public function read(Spreadsheet $workbook): array
    {
        $result = [];
        foreach (self::SHEETS as $field => $name) {
            $sheet = $workbook->getSheetByName($name) ?? throw new RuntimeException("Keep the {$name} sheet in the workbook.");
            $impactHeading = $field === 'nationality_code' ? $sheet->getCell('C3')->getValue() : null;
            if ($sheet->getCell('A3')->getValue() !== 'Serial No.' || $sheet->getCell('B3')->getValue() !== $name
                || ($field === 'nationality_code' && !in_array($impactHeading, ['Impact row', self::ORIGINAL_NATIONALITY], true))) {
                throw new RuntimeException("Keep the column headings on the {$name} sheet.");
            }
            $last = $sheet->getHighestDataRow();
            if ($last > self::MAX_ROWS + 3) {
                throw new RuntimeException("The {$name} sheet contains too many rows.");
            }
            if ($last < 4) {
                continue;
            }
            $lastColumn = 'C';
            $impactColumns = [];
            if ($field === 'nationality_code' && $sheet->getHighestDataColumn(3) !== 'C') {
                $lastColumn = $sheet->getHighestDataColumn(3);
                $headings = $sheet->rangeToArray('A3:' . $lastColumn . '3', calculateFormulas: false)[0];
                $labels = array_flip(ProgramWorkbookImpact::rowFields());
                foreach (array_slice($headings, 3, preserve_keys: true) as $offset => $label) {
                    if (!isset($labels[$label]) || in_array($labels[$label], $impactColumns, true)) {
                        throw new RuntimeException('Keep the impact headings on the Nationalities sheet.');
                    }
                    $impactColumns[$offset] = $labels[$label];
                }
                if (count($impactColumns) !== count($labels)) {
                    throw new RuntimeException('Keep every impact column on the Nationalities sheet.');
                }
            }
            foreach ($sheet->rangeToArray('A4:' . $lastColumn . $last, calculateFormulas: false, formatData: false) as $index => $cells) {
                [$serial, $value, $id] = $cells;
                $hasFigures = (bool) array_filter(array_slice($cells, 3), fn ($entry) => filled($entry));
                $clearSelections = $field !== 'nationality_code' && filled($serial) && blank($value);
                if (blank($value) && blank($id) && !$hasFigures && !$clearSelections) {
                    continue;
                }
                try {
                    $new = self::isNewReference($serial);
                    $serial = $new ? strtoupper(trim($serial))
                        : ProjectSerialNo::normalize($serial) ?? throw new RuntimeException('Enter an existing serial number or a NEW reference.');
                    if ($clearSelections) {
                        $result[$serial][$field] ??= [];
                        continue;
                    }
                    if (!is_string($value) || trim($value) === '' || str_starts_with($value, '=')) {
                        throw new RuntimeException('Choose a selection from the dropdown.');
                    }
                    if ($field === 'nationality_code') {
                        $figures = [];
                        foreach ($impactColumns as $offset => $impactField) {
                            if (filled($cells[$offset])) {
                                $figures[$impactField] = $cells[$offset];
                            }
                        }
                        if ($new || ($impactHeading === self::ORIGINAL_NATIONALITY && blank($id))) {
                            if (filled($id)) {
                                throw new RuntimeException('Leave the existing nationality reference blank for new projects.');
                            }
                            $result[$serial]['new_impact'][] = ['nationality' => trim($value), 'figures' => $figures];
                            continue;
                        }
                        if ($impactHeading === self::ORIGINAL_NATIONALITY) {
                            $original = trim((string) $id);
                            if (isset($result[$serial]['nationality_rows'][$original])) {
                                throw new RuntimeException('Use each original nationality only once.');
                            }
                            $result[$serial]['nationality_rows'][$original] = ['nationality' => trim($value), 'figures' => $figures];
                            continue;
                        }
                        if (!ctype_digit((string) $id) || isset($result[$serial][$field][$id])) {
                            throw new RuntimeException('Use each existing impact row only once.');
                        }
                        $result[$serial][$field][$id] = trim($value);
                        if ($figures) {
                            $result[$serial]['impact_values'][$id] = $figures;
                        }
                    } else {
                        $result[$serial][$field][] = trim($value);
                    }
                } catch (RuntimeException $error) {
                    throw new RuntimeException($name . ', row ' . ($index + 4) . ': ' . $error->getMessage());
                }
            }
        }

        return $result;
    }

    public function resolveNationalityRows(ProgramWorkbookChoices $choices, Project $project, array $rows): array
    {
        if (isset($rows['new_impact'])) {
            throw new RuntimeException('Keep Original nationality filled in for existing projects.');
        }
        if (!isset($rows['nationality_rows'])) {
            return $rows;
        }

        $current = $project->nationalityImpactRows->groupBy('nationality_code');
        foreach ($rows['nationality_rows'] as $original => $row) {
            $code = $choices->parse('nationality_code', $original);
            $matches = $current->get($code);
            if ($matches?->count() !== 1) {
                throw new RuntimeException('An original nationality could not be matched. Download a fresh workbook.');
            }
            $id = $matches->sole()->getKey();
            if (isset($rows['nationality_code'][$id])) {
                throw new RuntimeException('Use each original nationality only once.');
            }
            $rows['nationality_code'][$id] = $row['nationality'];
            $rows['impact_values'][$id] = $row['figures'];
        }

        return $rows;
    }

    public function preview(ProgramWorkbookChoices $choices, Project $project, array $rows, array $original, array $before, array $after, bool $preserveMissing = false): array
    {
        $current = $this->current($project);
        $changes = [];
        foreach (self::SHEETS as $field => $label) {
            if ($preserveMissing && !array_key_exists($field, $rows)) {
                continue;
            }
            $exported = $original[$field] ?? [];
            $parent = ProgramWorkbookChoices::PARENTS[$field] ?? null;
            $parentValue = $parent ? $after[$parent] : null;
            $previousParent = $parent ? $before[$parent] : null;
            $selected = [];
            foreach ($rows[$field] ?? [] as $key => $value) {
                $originalValues = $field === 'nationality_code' ? array_intersect_key($exported, [$key => true]) : $exported;
                $saved = null;
                foreach ($originalValues as $oldValue) {
                    $exportedLabel = $choices->display($field, (string) $oldValue, $previousParent);
                    if ($this->normalizeWorkbookLabel($value) === $this->normalizeWorkbookLabel($exportedLabel)) {
                        $saved = (string) $oldValue;
                        break;
                    }
                }
                $selection = $saved !== null && $parentValue === $previousParent
                    ? $saved : $choices->parse($field, $value, $parentValue);
                $selected[$key] = $selection;
            }
            if (count(array_unique($selected)) !== count($selected)) {
                throw new RuntimeException("Remove duplicate {$label} selections.");
            }
            if ($field === 'nationality_code') {
                ksort($selected);
                ksort($exported);
                if (array_keys($selected) !== array_keys($exported)) {
                    throw new RuntimeException('Keep every existing impact row on the Nationalities sheet.');
                }
                foreach ($selected as $id => $code) {
                    if ($code !== $exported[$id] && in_array($code, $exported, true)) {
                        throw new RuntimeException('The selected nationality already belongs to another existing impact row.');
                    }
                }
            } else {
                sort($selected, SORT_STRING);
                sort($exported, SORT_STRING);
            }
            if ($selected === $exported) {
                continue;
            }
            $actual = $current[$field];
            $field === 'nationality_code' ? ksort($actual) : sort($actual, SORT_STRING);
            if ($actual !== $exported) {
                throw new RuntimeException("{$label} changed after export. Download a fresh workbook.");
            }
            $changes[$field] = ['before' => $current[$field], 'after' => $selected];
        }

        return $changes;
    }

    private function normalizeWorkbookLabel(?string $label): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", $label ?? ''));
    }

    public function apply(Project $project, array $changes): void
    {
        if (!$changes) {
            return;
        }
        $current = $this->current($project);
        foreach ($changes as $field => $change) {
            if ($current[$field] !== $change['before']) {
                throw new RuntimeException("Project {$project->serial_no} selections changed after preview.");
            }
            $values = $change['after'];
            $saved = match ($field) {
                'goals' => $project->goals()->sync($values),
                'beneficiaryTypes' => $project->beneficiaryTypes()->sync($values),
                'city_new' => $project->update(['city_new' => $values]),
                'donation_child_category_id' => $project->update(['donation_child_category_id' => $values ? json_encode(array_map('intval', $values), JSON_THROW_ON_ERROR) : null]),
                'nationality_code' => $this->updateNationalities($project, $values, $change['before']),
            };
            if ($saved === false) {
                throw new RuntimeException("Project {$project->serial_no} selections could not be saved.");
            }
        }
    }

    public function validateChoices(ProgramWorkbookChoices $choices, Project $project, array $changes, array $before, array $after): void
    {
        $current = $this->current($project);
        foreach (self::SHEETS as $field => $label) {
            $parent = ProgramWorkbookChoices::PARENTS[$field] ?? null;
            $parentChanged = $parent && $before[$parent] !== $after[$parent];
            $selected = $changes[$field]['after'] ?? $current[$field];
            $pending = $parentChanged ? $selected : ($field === 'nationality_code'
                ? array_diff_assoc($selected, $current[$field])
                : array_diff($selected, $current[$field]));
            foreach ($pending as $value) {
                if (!array_key_exists($value, $choices->options($field, $parent ? $after[$parent] : null))) {
                    throw new RuntimeException("The {$label} choices changed after preview. Review the workbook again.");
                }
            }
        }
    }

    private function updateNationalities(Project $project, array $values, array $before): void
    {
        foreach (array_diff_assoc($values, $before) as $id => $code) {
            if ($project->nationalityImpactRows()->whereKey($id)->where('nationality_code', $before[$id])->update(['nationality_code' => $code]) !== 1) {
                throw new RuntimeException("Project {$project->serial_no} impact rows changed after preview.");
            }
        }
    }
}

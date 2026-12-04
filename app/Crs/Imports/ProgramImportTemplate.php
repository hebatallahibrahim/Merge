<?php

namespace App\Crs\Imports;

use App\Crs\Enums\ProjectStatus;
use App\Crs\Enums\ProjectSubPhase;
use App\Crs\Exports\ProjectExportColumns;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\NamedRange;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ProgramImportTemplate
{
    // Source workbook columns, in the order of the New Program form.
    private const SECTIONS = [
        'Project Basic Information' => ['A', 'B', 'C', 'D', 'E', 'G', 'AE', 'K', 'F', 'H', 'I', 'L', 'J', 'M', 'N'],
        'Project Operation Compliance' => ['P', 'Q', 'U', 'S', 'Objection', 'Objection Reason', 'R', 'T'],
        'Project Progress Tracking' => ['W' => 'Phase', 'Sub-phase', 'X' => 'Progress Notes'],
        'In-Kind' => ['BX', 'BY', 'CA', 'BZ' => 'In-Kind Description', 'CE', 'CD', 'CG', 'CB', 'CI', 'CC', 'CF', 'Valuation Link', 'CH'],
        'Financial' => ['AA', 'Z', 'AB'],
        'Classification' => ['AF', 'AG', 'AH', 'AM', 'AD', 'AK', 'AL', 'AI', 'AJ', 'AO', 'AP', 'AN'],
        'Impact' => ['AR', 'AS', 'AU', 'AV', 'AT', 'AX', 'AY', 'AW', 'BA', 'BB', 'AZ', 'BD', 'BE', 'BC', 'BR', 'BO', 'BP', 'BQ', 'BK', 'BL', 'BM', 'BN', 'BS', 'BT', 'BU', 'BJ', 'BF', 'BG', 'BH', 'BI', 'BV'],
        'Documentation' => ['CK', 'CL', 'CM', 'CN'],
        'General Notes' => ['Notes'],
    ];

    public function write(string $source, string $destination): void
    {
        $workbook = IOFactory::load($source);
        $legacy = $workbook->getSheet(0);
        $sheet = $workbook->createSheet(0)->setTitle('New Projects');
        $columns = $this->layout($legacy, $sheet);
        foreach (['Start Date', 'End Date'] as $label) {
            $sheet->getColumnDimension($columns[$label])->setWidth(18);
        }
        $workbook->removeSheetByIndex(1);
        $workbook->setActiveSheetIndex(0);
        $phases = ProjectStatus::selectableOptions();

        $phaseColumn = $columns['Phase'];
        $subPhaseColumn = $columns['Sub-phase'];
        $sheet->getColumnDimension($phaseColumn)->setWidth(30);
        $sheet->getColumnDimension($subPhaseColumn)->setWidth(44);
        $sheet->getComment('A6')->getText()->createTextRun(
            'Leave Serial No. blank to generate one for a new project. Enter a Project Title for each row.',
        );

        $options = $workbook->createSheet()->setTitle('Phase options');
        $column = 1;
        foreach ($phases as $phase => $label) {
            $subPhases = array_values(ProjectSubPhase::optionsFor($phase));
            foreach ($subPhases as $offset => $subPhase) {
                $options->setCellValue([$column, $offset + 1], $subPhase);
            }
            $letter = Coordinate::stringFromColumnIndex($column++);
            $name = 'phase_' . str_replace(['-', ' '], '_', $label);
            $range = sprintf('$%s$1:$%s$%d', $letter, $letter, count($subPhases));
            $workbook->addNamedRange(new NamedRange($name, $options, $range));
        }

        $options->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
        $this->dropdown($sheet, $phaseColumn . '7', $phaseColumn . '7:' . $phaseColumn . '1000', '"' . implode(',', $phases) . '"');
        $phaseCell = '$' . $phaseColumn . '7';
        $formula = 'INDIRECT(IF(' . $phaseCell . '="","phase_Pre_Approval","phase_"&SUBSTITUTE(SUBSTITUTE(' . $phaseCell . ',"-","_")," ","_")))';
        $this->dropdown($sheet, $subPhaseColumn . '7', $subPhaseColumn . '7:' . $subPhaseColumn . '1000', $formula);

        try {
            (new Xlsx($workbook))->save($destination);
        } finally {
            $workbook->disconnectWorksheets();
        }
    }

    private function layout(Worksheet $legacy, Worksheet $sheet): array
    {
        $sheet->setCellValue('A1', 'New Projects Import Template');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16);
        $sheet->setCellValue('A2', 'Enter one project per row. Leave Serial No. blank to generate it automatically.');
        $sheet->setCellValue('A3', 'Enter data in the columns with headings. Black columns separate form sections.');
        $sheet->getRowDimension(5)->setRowHeight(23);
        $sheet->getRowDimension(6)->setRowHeight(48);
        $sheet->freezePane('D7');

        $column = 1;
        $positions = [];
        foreach (self::SECTIONS as $section => $fields) {
            if ($column > 1) {
                $divider = Coordinate::stringFromColumnIndex($column++);
                $sheet->getColumnDimension($divider)->setWidth(2.5);
                $sheet->getStyle("{$divider}5:{$divider}1000")->getFill()
                    ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('000000');
            }
            $start = Coordinate::stringFromColumnIndex($column);
            foreach ($fields as $key => $field) {
                $source = is_string($key) ? $key : (ctype_upper($field) && strlen($field) <= 2 ? $field : null);
                $label = $source === $field ? trim((string) $legacy->getCell($source . '6')->getValue()) : $field;
                $label = $label === 'Program/ Project Title'
                    ? 'Project Title'
                    : str_replace('Program ', 'Project ', $label);
                $target = Coordinate::stringFromColumnIndex($column++);
                $positions[$label] = $target;
                $sheet->setCellValue($target . '6', $label);
                $sheet->duplicateStyle($legacy->getStyle(($source ?? 'W') . '6'), $target . '6');
                $sheet->getStyle($target . '6')->getAlignment()->setWrapText(true);
                $width = $source ? $legacy->getColumnDimension($source)->getWidth() : 22;
                $minimumWidth = match ($source) {
                    'R' => ProjectExportColumns::REPORT_DUE_DATE_WIDTHS['interim_report_due_date'],
                    'T' => ProjectExportColumns::REPORT_DUE_DATE_WIDTHS['completion_report_due_date'],
                    default => 15,
                };
                $sheet->getColumnDimension($target)->setWidth(max($minimumWidth, $width));
                if ($source && $source !== 'W' && $legacy->dataValidationExists($source . '7')) {
                    $validation = clone $legacy->getDataValidation($source . '7');
                    $sheet->setDataValidation($target . '7', $validation->setSqref($target . '7:' . $target . '1000'));
                }
            }
            $end = Coordinate::stringFromColumnIndex($column - 1);
            if ($start !== $end) {
                $sheet->mergeCells($start . '5:' . $end . '5');
            }
            $sheet->setCellValue($start . '5', $section);
            $sheet->getStyle($start . '5:' . $end . '5')->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '334155']],
            ]);
        }

        return $positions;
    }

    private function dropdown(Worksheet $sheet, string $cell, string $range, string $formula): void
    {
        $sheet->getDataValidation($cell)
            ->setSqref($range)
            ->setType(DataValidation::TYPE_LIST)
            ->setAllowBlank(true)
            ->setShowDropDown(true)
            ->setShowErrorMessage(true)
            ->setError('Choose a value from the list.')
            ->setFormula1($formula);
    }
}

<?php

namespace App\Crs\Exports;

use Illuminate\Database\Eloquent\Builder;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProgramReportWorkbook
{
    public function download(Builder $query, string $filename, array $selectedKeys = []): StreamedResponse
    {
        return response()->streamDownload(
            fn () => $this->write($query, 'php://output', $selectedKeys),
            $filename . '.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    public function write(Builder $query, string $destination, array $selectedKeys = []): void
    {
        $columns = ProjectExportColumns::all();
        if ($selectedKeys) {
            $columns = array_intersect_key($columns, array_flip($selectedKeys));
        }

        $writer = new Writer;
        $writer->openToFile($destination);

        try {
            $sheet = $writer->getCurrentSheet();
            $sheet->setName('Projects')->setSheetView((new SheetView)->setFreezeRow(2));
            $widths = [];
            foreach ($columns as $field => $column) {
                $heading = $column->getHeading();
                $width = match ($field) {
                    'project_code' => 24,
                    'start_date', 'end_date' => 18,
                    'title' => 40,
                    'description', 'donation_description', 'notes', 'why_pendding', 'objection_reason' => 52,
                    'cities', 'city_new', 'partner', 'goals', 'beneficiaryTypes', 'sub_phase', 'status' => 30,
                    'documents_link', 'media_link', 'air_link', 'program_report_link', 'tracking_link', 'valuation_link',
                    'bill_of_lading', 'delivery_confirmation' => 32,
                    default => ProjectExportColumns::REPORT_DUE_DATE_WIDTHS[$field] ?? max(14, mb_strlen($heading) + 4),
                };
                $widths[$field] = $width;
                $sheet->setColumnWidth($width, count($widths));
            }
            $header = (new Style)->setFontBold()->setFontColor('FFFFFF')->setBackgroundColor('334155')
                ->setCellVerticalAlignment(CellVerticalAlignment::CENTER);
            $writer->addRow(Row::fromValues(
                array_values(array_map(fn ($column) => $column->getHeading(), $columns)), $header,
            )->setHeight(21));

            $bodyStyle = (new Style)->setCellVerticalAlignment(CellVerticalAlignment::TOP)->setShouldWrapText(false);
            $wrapStyle = (clone $bodyStyle)->setShouldWrapText();
            $query = ProjectExportRows::eagerLoad(clone $query, $columns)->orderBy('crs_projects.id');
            $query->chunk(500, function ($programs) use ($writer, $columns, $bodyStyle, $wrapStyle, $widths): void {
                $map = ProjectExportRows::mapper($columns, $programs);
                foreach ($programs as $program) {
                    $cells = [];
                    foreach ($map($program) as $field => $value) {
                        $wrap = is_string($value) && $widths[$field] >= 30
                            && (mb_strlen($value) > $widths[$field] || str_contains($value, "\n"));
                        $cells[] = is_string($value)
                            ? new StringCell($value, $wrap ? $wrapStyle : $bodyStyle)
                            : Cell::fromValue($value, $bodyStyle);
                    }
                    $writer->addRow((new Row($cells))->setHeight(17));
                }
            });
        } finally {
            $writer->close();
        }
    }
}

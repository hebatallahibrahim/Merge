<?php

declare(strict_types=1);

namespace App\Domain\Report\Support;

use App\Domain\Payment\Support\ProjectFinances;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Support\ProjectTimeline;
use App\Domain\Project\Support\WorkStatus;
use Illuminate\Database\Eloquent\Builder;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Excel downloads: the KPIs with their bases and the wells behind them,
 * and the projects list with each well's record and money.
 *
 * Built straight to the response rather than through Filament's export,
 * which needs a queue worker the live server does not run.
 */
final class KpiExport
{
    public static function download(ProjectKpis $kpis): StreamedResponse
    {
        $book = new Spreadsheet;

        $sheet = $book->getActiveSheet()->setTitle('KPIs');
        $sheet->fromArray(['KPI', 'Value', 'Worked out from'], null, 'A1');
        $row = 2;

        foreach ($kpis->figures() as $figure) {
            $sheet->fromArray([$figure['label'], $figure['value'], $figure['basis']], null, "A{$row}");
            $row++;
        }

        self::projects($book->createSheet()->setTitle('Projects'), $kpis->scope());

        return self::stream($book, 'wms-performance-'.today()->toDateString().'.xlsx');
    }

    public static function projectsDownload(Builder $query): StreamedResponse
    {
        $book = new Spreadsheet;
        self::projects($book->getActiveSheet()->setTitle('Projects'), $query);

        return self::stream($book, 'wms-projects-'.today()->toDateString().'.xlsx');
    }

    private static function projects($sheet, Builder $query): void
    {
        $sheet->fromArray([
            'Project ID', 'Stage', 'Status', 'Country', 'District', 'Village', 'Well type', 'Partner', 'Owner',
            'Next action', 'Next action due', 'Stage target', 'Received on', 'Completed', 'Closed', 'Archived',
            'Approved Budget', 'Funds Received', 'Committed Amount', 'Paid to Partner', 'Other Expenses', 'Funding Gap', 'Available Balance', 'Currency',
        ], null, 'A1');

        $row = 2;

        (clone $query)->with(['country', 'wellType', 'implementer', 'projectOwner', 'donation'])->orderBy('id')
            ->chunk(200, function ($projects) use ($sheet, &$row) {
                foreach ($projects as $project) {
                    /** @var Project $project */
                    $f = ProjectFinances::of($project);

                    $sheet->fromArray([
                        $project->project_id,
                        $project->status->label(),
                        WorkStatus::of($project)->label(),
                        $project->country?->name,
                        $project->district,
                        $project->village,
                        $project->wellType?->name,
                        $project->implementer?->name,
                        $project->projectOwner?->name,
                        $project->next_action,
                        $project->next_action_due?->toDateString(),
                        ProjectTimeline::targetDate($project)?->toDateString(),
                        $project->created_at?->toDateString(),
                        $project->completed_at?->toDateString(),
                        $project->closed_at?->toDateString(),
                        $project->archived_at?->toDateString(),
                        $f['budget'], $f['received'], $f['committed'], $f['paid'], $f['expenses'], $f['gap'], $f['balance'], $f['currency'],
                    ], null, "A{$row}", true);
                    $row++;
                }
            });
    }

    private static function stream(Spreadsheet $book, string $name): StreamedResponse
    {
        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}

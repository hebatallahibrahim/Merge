<?php

declare(strict_types=1);

namespace App\Domain\Project\Actions;

use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Reads the workbook and hands its sheets to the importer.
 *
 * Column headers are matched loosely: the template ships with friendly
 * labels, but a file that has been edited or re-saved often loses the
 * exact wording, and failing on that would be needless.
 */
final class ProcessHistoricalImport
{
    /** Sheet name to the keys the importer expects. */
    private const SHEETS = [
        'Projects' => [
            'project id' => 'project_id',
            'country' => 'country',
            'region' => 'region',
            'project type' => 'well_type',
            'well type' => 'well_type',
            'village' => 'village',
            'partner' => 'partner',
            'stage' => 'status',
            'status' => 'status',
            'cost' => 'contracted_amount',
            'funds received' => 'amount_received',
            'actual depth' => 'actual_depth',
            'completion date' => 'completed_at',
            'closed on' => 'closed_at',
            'donor name' => 'donor_name',
            'dedication' => 'dedication',
            'note' => 'note',
        ],
        'Payments' => [
            'project id' => 'project_id',
            'direction' => 'direction',
            'amount' => 'amount',
            'installment' => 'installment_percentage',
            'date' => 'occurred_at',
            'note' => 'note',
        ],
        'Engineering' => [
            'project id' => 'project_id',
            'stage' => 'stage',
            'status' => 'status',
            'completed on' => 'completed_at',
            'approved by' => 'approved_by',
            'note' => 'note',
        ],
        'Documents' => [
            'project id' => 'project_id',
            'stage' => 'stage',
            'title' => 'title',
            'type' => 'type',
            'link' => 'url',
            'dated' => 'document_date',
            'note' => 'note',
        ],
    ];

    public function __construct(private readonly ImportHistoricalProjects $importer)
    {
    }

    /** @return array{imported: int, errors: array<int, string>} */
    public function handle(string $path, bool $dryRun = true): array
    {
        if (! is_file($path)) {
            return ['imported' => 0, 'errors' => ['The uploaded file could not be found.']];
        }

        try {
            $book = IOFactory::load($path);
        } catch (\Throwable $e) {
            return ['imported' => 0, 'errors' => ['The file could not be opened: '.$e->getMessage()]];
        }

        $sheets = [];

        foreach (self::SHEETS as $name => $map) {
            $sheet = $book->getSheetByName($name);
            $sheets[$name] = $sheet === null ? [] : $this->rows($sheet->toArray(), $map);
        }

        if ($sheets['Projects'] === []) {
            return ['imported' => 0, 'errors' => ['The Projects sheet is empty or missing.']];
        }

        return $this->importer->handle(
            $sheets['Projects'],
            $sheets['Payments'],
            $sheets['Engineering'],
            $sheets['Documents'],
            $dryRun,
        );
    }

    /**
     * @param  array<int, array<int, mixed>>  $raw
     * @param  array<string, string>  $map
     * @return array<int, array<string, mixed>>
     */
    private function rows(array $raw, array $map): array
    {
        $header = array_shift($raw);

        if ($header === null) {
            return [];
        }

        $columns = [];

        foreach ($header as $index => $label) {
            $clean = mb_strtolower(trim((string) $label));
            $clean = trim(str_replace(['*', '(usd)', '(m)'], '', $clean));

            foreach ($map as $needle => $key) {
                if ($clean === $needle || str_starts_with($clean, $needle)) {
                    $columns[$index] = $key;
                    break;
                }
            }
        }

        $rows = [];

        foreach ($raw as $line) {
            $row = [];

            foreach ($columns as $index => $key) {
                $row[$key] = is_string($line[$index] ?? null)
                    ? trim($line[$index])
                    : ($line[$index] ?? null);
            }

            // Skip the blank rows spreadsheets leave behind.
            if (array_filter($row, fn ($v) => $v !== null && $v !== '') !== []) {
                $rows[] = $row;
            }
        }

        return $rows;
    }
}

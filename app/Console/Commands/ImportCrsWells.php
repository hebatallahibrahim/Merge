<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Project\Actions\ImportCrsWellProjects;
use Illuminate\Console\Command;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Reads a CRS "Export Data" workbook and brings its well programmes in.
 *
 * Dry run by default: the whole import is attempted and rolled back, so
 * every problem is listed before anything is saved.
 */
class ImportCrsWells extends Command
{
    protected $signature = 'wms:import-crs-wells
        {file : Path to the .xlsx exported from the CRS Projects screen}
        {--commit : Save the projects. Without it nothing is written.}';

    protected $description = 'One-time import of water-well programmes from a CRS Excel export';

    public function handle(ImportCrsWellProjects $import): int
    {
        $path = (string) $this->argument('file');

        if (! is_file($path)) {
            $this->error("File not found: {$path}");

            return self::FAILURE;
        }

        try {
            $sheet = IOFactory::load($path)->getSheet(0);
        } catch (\Throwable $e) {
            $this->error('The file could not be opened: '.$e->getMessage());

            return self::FAILURE;
        }

        $cells = $sheet->toArray(null, true, false, false);
        // A CSV re-saved from Excel can carry a byte-order mark on the
        // first heading, which would hide the Program Code column.
        $headings = array_map(
            fn ($h) => trim(str_replace("\u{FEFF}", '', (string) $h), " \t\n\r\0\x0B\""),
            array_shift($cells) ?? [],
        );

        $rows = array_map(
            fn (array $cells) => array_combine($headings, array_pad($cells, count($headings), null)),
            $cells,
        );

        $commit = (bool) $this->option('commit');
        $result = $import->handle($rows, dryRun: ! $commit);

        foreach ($result['skipped'] as $line) {
            $this->line("  skipped  {$line}");
        }

        if ($result['errors'] !== []) {
            $this->newLine();
            $this->error('Nothing was imported. Fix these and run again:');

            foreach ($result['errors'] as $error) {
                $this->line("  - {$error}");
            }

            return self::FAILURE;
        }

        if ($result['partners_created'] !== []) {
            $this->newLine();
            $this->info('New partners '.($commit ? 'created' : 'to be created').':');

            foreach ($result['partners_created'] as $name) {
                $this->line("  + {$name}");
            }
        }

        $this->newLine();
        $this->info(sprintf(
            '%s %d projects from %d CRS programmes (%d rows skipped).',
            $commit ? 'Imported' : 'Ready to import',
            $result['imported'],
            $result['programmes'],
            count($result['skipped']),
        ));

        if (! $commit) {
            $this->warn('Dry run: nothing was saved. Add --commit to import.');
        }

        return self::SUCCESS;
    }
}

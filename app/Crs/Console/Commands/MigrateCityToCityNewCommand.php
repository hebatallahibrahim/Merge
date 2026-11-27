<?php

namespace App\Crs\Console\Commands;

use App\Crs\Helpers\CityMigrationMapper;
use App\Crs\Models\Project;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MigrateCityToCityNewCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'projects:migrate-city-to-city-new
                            {--dry-run : Show what would be updated without writing to the database}
                            {--limit= : Limit number of projects to process}
                            {--chunk=50 : Process this many projects per batch (reduces memory)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Migrate old city column values to city_new using the mapper (does not overwrite city)';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $limit = $this->option('limit') ? (int) $this->option('limit') : null;
        $chunkSize = max(10, (int) ($this->option('chunk') ?: 50));

        if ($dryRun) {
            return $this->handleDryRunDistinct();
        }

        $query = Project::query()
            ->whereNotNull('city')
            ->where('city', '!=', '');

        $total = $limit ? min($limit, $query->count()) : $query->count();
        if ($total === 0) {
            $this->info('No projects with non-empty city found.');

            return self::SUCCESS;
        }

        $this->info("Processing {$total} project(s) in chunks of {$chunkSize}...");

        $updated = 0;
        $skipped = 0;
        $errors = 0;

        $processQuery = clone $query;
        // chunk() overrides limit(), so --limit was ignored; count processed rows instead (BUG-032).
        $processed = 0;

        $processQuery->chunk($chunkSize, function ($projects) use (&$updated, &$skipped, &$errors, &$processed, $limit) {
            $rows = [];
            foreach ($projects as $project) {
                if ($limit && $processed >= $limit) {
                    break;
                }
                $processed++;
                $oldCity = trim((string) $project->getRawOriginal('city'));
                $country = trim((string) ($project->country ?? ''));
                $mapped = $country !== ''
                    ? CityMigrationMapper::mapForCountry($oldCity, $country)
                    : CityMigrationMapper::map($oldCity);

                if (empty($mapped)) {
                    $skipped++;
                    $rows[] = [$project->id, $project->sub_code ?? '-', $oldCity, '(skipped - no mapping)', 'skip'];

                    continue;
                }

                try {
                    $project->city_new = $mapped;
                    $project->saveQuietly();
                    $rows[] = [$project->id, $project->sub_code ?? '-', $oldCity, implode(', ', $mapped), 'updated'];
                    $updated++;
                } catch (\Throwable $e) {
                    $errors++;
                    $rows[] = [$project->id, $project->sub_code ?? '-', $oldCity, implode(', ', $mapped), 'ERROR: '.$e->getMessage()];
                    $this->error("Project {$project->id}: {$e->getMessage()}");
                }
            }

            $this->table(['ID', 'Sub Code', 'Old City', 'New city_new', 'Status'], $rows);

            if ($limit && $processed >= $limit) {
                return false; // stop chunking
            }
        });

        $this->newLine();
        $this->info("Summary: {$updated} updated, {$skipped} skipped (no mapping), {$errors} errors.");

        return $errors > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Dry run: show mapping for distinct (city, country) values only.
     */
    protected function handleDryRunDistinct(): int
    {
        ini_set('memory_limit', '768M');
        $this->warn('DRY RUN - showing distinct city mappings (no changes written).');

        $pairs = DB::table('crs_projects')
            ->whereNotNull('city')
            ->where('city', '!=', '')
            ->select('city', 'country')
            ->distinct()
            ->orderBy('city')
            ->get();

        if ($pairs->isEmpty()) {
            $this->info('No projects with non-empty city found.');

            return self::SUCCESS;
        }

        $rows = [];
        foreach ($pairs as $row) {
            $oldCity = trim((string) ($row->city ?? ''));
            $country = trim((string) ($row->country ?? ''));
            // Use map() only: avoids loading pragmarx/countries (prevents memory exhaustion)
            $mapped = CityMigrationMapper::map($oldCity);

            $replaced = empty($mapped) ? '(skipped)' : implode(', ', $mapped);
            $rows[] = [$oldCity, $country ?: '-', $replaced];
        }

        $this->table(['City (old)', 'Country', 'Replaced cities'], $rows);
        $this->newLine();
        $this->info(sprintf('Summary: %d distinct city values shown.', $pairs->count()));
        $this->warn('Run without --dry-run to apply changes to projects.');

        return self::SUCCESS;
    }
}

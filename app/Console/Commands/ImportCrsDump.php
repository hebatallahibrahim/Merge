<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Loads a CRS MySQL backup (the CRS's own "Backup" page format: one
 * CREATE TABLE plus one multi-row INSERT per table) into the merged
 * database. Used locally now, and for the production move later.
 *
 * Reads the dump as text and inserts through Laravel, so it works on SQLite
 * as well as MySQL. Two tables are renamed on the way in (projects and users
 * clash with the wells module), and the CRS class names stored in morph
 * columns (App\Models\User ...) become App\Crs\Models\User.
 */
class ImportCrsDump extends Command
{
    protected $signature = 'crs:import-dump
        {path : The CRS .sql backup}
        {--fresh : Empty the CRS tables first}';

    protected $description = 'Import a CRS database backup into the CRS tables';

    /** Tables whose names clash with the wells module. */
    private const RENAME = ['projects' => 'crs_projects', 'users' => 'crs_users'];

    /**
     * Not imported: tenancy is gone, and the framework tables (cache, jobs,
     * sessions, ...) are shared with the wells module and hold nothing worth
     * moving.
     */
    private const SKIP = [
        'tenants', 'domains', 'migrations', 'cache', 'cache_locks', 'jobs', 'job_batches',
        'failed_jobs', 'sessions', 'password_reset_tokens',
    ];

    /** Shared tables that also hold wells rows: only CRS rows are removed by --fresh. */
    private const SHARED = ['notifications' => 'notifiable_type'];

    public function handle(): int
    {
        $path = (string) $this->argument('path');

        if (! is_readable($path)) {
            $this->error("Cannot read {$path}");

            return self::FAILURE;
        }

        $sql = (string) file_get_contents($path);
        $tables = $this->parse($sql);

        Schema::disableForeignKeyConstraints();

        try {
            DB::transaction(function () use ($tables): void {
                if ($this->option('fresh')) {
                    foreach (array_keys($tables) as $table) {
                        $this->empty($table);
                    }
                }

                foreach ($tables as $table => ['columns' => $columns, 'rows' => $rows]) {
                    $this->load($table, $columns, $rows);
                }
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        return self::SUCCESS;
    }

    /**
     * @return array<string, array{columns: list<string>, rows: list<list<string|null>>}>
     */
    private function parse(string $sql): array
    {
        preg_match_all('/CREATE TABLE `(\w+)` \((.*?)\n\) ENGINE/s', $sql, $creates, PREG_SET_ORDER);

        $tables = [];

        foreach ($creates as [, $table, $body]) {
            if (in_array($table, self::SKIP, true)) {
                continue;
            }

            preg_match_all('/^\s*`(\w+)` /m', $body, $cols);
            $tables[$table] = ['columns' => $cols[1], 'rows' => []];
        }

        $offset = 0;

        while (preg_match('/^INSERT INTO `(\w+)` VALUES\s*/m', $sql, $m, PREG_OFFSET_CAPTURE, $offset)) {
            $table = $m[1][0];
            $offset = $m[0][1] + strlen($m[0][0]);
            [$rows, $offset] = $this->values($sql, $offset);

            if (isset($tables[$table])) {
                array_push($tables[$table]['rows'], ...$rows);
            }
        }

        return $tables;
    }

    /**
     * Reads "(...),(...);" starting at $offset.
     *
     * @return array{0: list<list<string|null>>, 1: int}
     */
    private function values(string $sql, int $i): array
    {
        $rows = [];
        $length = strlen($sql);

        while ($i < $length) {
            while ($i < $length && ctype_space($sql[$i])) {
                $i++;
            }

            if ($sql[$i] === ';') {
                return [$rows, $i + 1];
            }

            if ($sql[$i] === ',') {
                $i++;

                continue;
            }

            if ($sql[$i] !== '(') {
                throw new RuntimeException("Unexpected '{$sql[$i]}' at byte {$i}");
            }

            $i++;
            $row = [];

            while (true) {
                if ($sql[$i] === "'") {
                    $i++;
                    $value = '';

                    while ($sql[$i] !== "'") {
                        if ($sql[$i] === '\\') {
                            $next = $sql[$i + 1];
                            $value .= match ($next) {
                                'n' => "\n",
                                'r' => "\r",
                                't' => "\t",
                                '0' => "\0",
                                'Z' => "\x1A",
                                default => $next,
                            };
                            $i += 2;

                            continue;
                        }

                        $value .= $sql[$i++];
                    }

                    $i++;
                    $row[] = $value;
                } else {
                    $start = $i;

                    while ($sql[$i] !== ',' && $sql[$i] !== ')') {
                        $i++;
                    }

                    $raw = trim(substr($sql, $start, $i - $start));
                    $row[] = strtoupper($raw) === 'NULL' ? null : $raw;
                }

                if ($sql[$i] === ',') {
                    $i++;

                    continue;
                }

                $i++; // ')'
                break;
            }

            $rows[] = $row;
        }

        throw new RuntimeException('Dump ended inside an INSERT');
    }

    private function empty(string $table): void
    {
        $target = self::RENAME[$table] ?? $table;

        if (isset(self::SHARED[$table])) {
            DB::table($target)->where(self::SHARED[$table], 'like', 'App\\Crs\\%')->delete();

            return;
        }

        DB::table($target)->delete();
    }

    /**
     * @param  list<string>  $columns
     * @param  list<list<string|null>>  $rows
     */
    private function load(string $table, array $columns, array $rows): void
    {
        $target = self::RENAME[$table] ?? $table;

        if (! Schema::hasTable($target)) {
            $this->warn("skip {$table}: no {$target} table");

            return;
        }

        // Keep only the columns the merged schema has.
        $keep = array_values(array_intersect($columns, Schema::getColumnListing($target)));
        $index = array_flip($columns);

        // Stay well under SQLite's and MySQL's bound-parameter limits.
        $chunk = max(1, intdiv(2000, max(1, count($keep))));

        foreach (array_chunk($rows, $chunk) as $batch) {
            DB::table($target)->insert(array_map(function (array $row) use ($keep, $index): array {
                $record = [];

                foreach ($keep as $column) {
                    $record[$column] = $this->value($row[$index[$column]] ?? null);
                }

                return $record;
            }, $batch));
        }

        $this->line(sprintf('%-34s %6d rows', $target, count($rows)));
    }

    /** CRS class names (morph types, notification classes) moved under App\Crs. */
    private function value(?string $value): ?string
    {
        if ($value !== null && str_starts_with($value, 'App\\') && ! str_starts_with($value, 'App\\Crs\\')) {
            return 'App\\Crs\\'.substr($value, 4);
        }

        return $value;
    }
}

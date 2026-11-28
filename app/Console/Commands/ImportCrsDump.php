<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Loads a CRS MySQL backup (the CRS's own "Backup" page format: one
 * CREATE TABLE plus one multi-row INSERT per table) into the merged
 * database. Used locally now, and for the production move later.
 *
 * Reads the dump as text and inserts through Laravel, so it works on SQLite
 * as well as MySQL. On the way in:
 * - CRS programmes go to crs_projects (projects is the wells table).
 * - CRS accounts are merged into the shared users table by email. When a
 *   wells account has the same email, it is kept as it is (name, password
 *   and wells role) and gains the CRS roles. Every column that points at a
 *   CRS user is moved to the merged account's id.
 * - CRS class names stored in the data become App\Crs\..., except the user
 *   class, which is the shared App\Models\User.
 *
 * --fresh empties the CRS tables first, for rehearsing the move before go
 * live. Accounts are never deleted; they are matched by email again.
 */
class ImportCrsDump extends Command
{
    protected $signature = 'crs:import-dump
        {path : The CRS .sql backup}
        {--fresh : Empty the CRS tables first}
        {--files= : The CRS server\'s storage/app folder: copies avatars, discussion attachments and the import template}';

    protected $description = 'Import a CRS database backup into the CRS tables';

    private const RENAME = ['projects' => 'crs_projects'];

    /**
     * Not imported: tenancy is gone, and the framework tables (cache, jobs,
     * sessions, ...) are shared with the wells module and hold nothing worth
     * moving.
     */
    private const SKIP = [
        'tenants', 'domains', 'migrations', 'cache', 'cache_locks', 'jobs', 'job_batches',
        'failed_jobs', 'sessions', 'password_reset_tokens',
    ];

    /**
     * Shared tables the wells module writes to as well (account changes are
     * logged), whose ids nothing points at: rows get new ids, so they cannot
     * collide with wells rows.
     */
    private const RENUMBER = ['activity_log'];

    /**
     * Stamped on every activity row this command loads (the CRS leaves
     * batch_uuid empty), so --fresh can take them out again without
     * touching what the merged app has logged since.
     */
    public const IMPORT_BATCH = '00000000-0000-4000-8000-00000000c125';

    /** Columns holding a CRS user id. */
    private const USER_COLUMNS = [
        'program_comments' => ['user_id'],
        'comment_mentions' => ['mentioned_user_id'],
        'program_comment_likes' => ['user_id'],
        'program_discussion_subscriptions' => ['user_id'],
        'report_histories' => ['user_id'],
        'saved_report_types' => ['user_id'],
        'imports' => ['user_id'],
        'exports' => ['user_id'],
    ];

    /** [type column, id column] pairs that may point at a CRS user. */
    private const USER_MORPHS = [
        'model_has_roles' => [['model_type', 'model_id']],
        'model_has_permissions' => [['model_type', 'model_id']],
        'notifications' => [['notifiable_type', 'notifiable_id']],
        'activity_log' => [['causer_type', 'causer_id'], ['subject_type', 'subject_id']],
    ];

    /** The user class as the CRS stored it, and as it is stored here. */
    private const CRS_USER_CLASS = 'App\\Models\\User';

    /** @var array<string, int> CRS user id => merged users.id */
    private array $userIds = [];

    /** @var array<string, int> rows left out per table, because their user is gone */
    private array $orphans = [];

    public function handle(): int
    {
        $path = (string) $this->argument('path');

        if (! is_readable($path)) {
            $this->error("Cannot read {$path}");

            return self::FAILURE;
        }

        // Checked before anything is loaded, so a mistyped folder stops the run
        // instead of leaving the data in without its files.
        $files = $this->option('files');
        if ($files !== null && ! is_dir($files.'/private')) {
            $this->error("{$files} is not a CRS storage/app folder (no private/ inside)");

            return self::FAILURE;
        }

        $tables = $this->parse((string) file_get_contents($path));
        $users = $tables['users'] ?? ['columns' => [], 'rows' => []];
        unset($tables['users']);

        Schema::disableForeignKeyConstraints();

        try {
            DB::transaction(function () use ($tables, $users): void {
                if ($this->option('fresh')) {
                    foreach ($tables as $table => ['columns' => $columns, 'rows' => $rows]) {
                        $this->empty($table, $columns, $rows);
                    }
                }

                $this->mergeUsers($users['columns'], $users['rows']);

                foreach ($tables as $table => ['columns' => $columns, 'rows' => $rows]) {
                    $this->load($table, $columns, $rows);
                }
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        foreach ($this->orphans as $table => $count) {
            $this->warn("{$table}: {$count} rows left out, their CRS user no longer exists");
        }

        if ($files !== null) {
            $this->copyFiles($files);
        }

        // One counter for both modules since the merge: wells the wells
        // module numbered with a number the CRS already used get a new one.
        $this->call('wells:renumber-shared');

        // The programmes may be new rows now: link the wells to them again.
        $this->call('wells:link-crs');

        // --fresh reloads the CRS roles and permissions, which drops what the
        // go-live access decisions added (wells admins as super_admin,
        // super_admin's View:UserManagement). Found in the dry run, 28
        // November 2026: a retried import locked the admins out of the CRS.
        $this->call('merge:grant-access');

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

    /**
     * Clears a CRS table before --fresh loads it again.
     *
     * notifications and activity_log also hold wells rows, so only the CRS
     * ones go: notifications by id (the CRS's are Filament's own type, so the
     * type can't tell them apart; their uuids can), activity by the import
     * stamp. The merge dry run of 28 November 2026 found a second run failing
     * on duplicate notifications, and the old blanket delete wiping the
     * activity the wells side had logged.
     *
     * @param  list<string>  $columns
     * @param  list<list<string|null>>  $rows
     */
    private function empty(string $table, array $columns = [], array $rows = []): void
    {
        $target = self::RENAME[$table] ?? $table;

        if (! Schema::hasTable($target)) {
            return;
        }

        if ($table === 'notifications') {
            $at = array_search('id', $columns, true);
            $ids = $at === false ? [] : array_column($rows, $at);

            foreach (array_chunk($ids, 500) as $chunk) {
                DB::table($target)->whereIn('id', $chunk)->delete();
            }

            DB::table($target)->where('type', 'like', 'App\\Crs\\%')->delete();

            return;
        }

        if ($table === 'activity_log') {
            DB::table($target)->where('batch_uuid', self::IMPORT_BATCH)->delete();

            return;
        }

        DB::table($target)->delete();
    }

    /**
     * Matches each CRS account to a users row by email, creating one when
     * there is none. A new account has no wells role, so it opens the CRS
     * only.
     *
     * @param  list<string>  $columns
     * @param  list<list<string|null>>  $rows
     */
    /**
     * The CRS uploads that the data points at, from its storage/app folder:
     *
     * - private/program-discussions: comment attachments, by programme id,
     *   which the import keeps, so they go across as they are.
     * - private/user-avatars/{id}: moved to the user's merged id, matching
     *   the avatar paths rewritten in mergeUsers().
     * - templates: the programme import template the CRS offers for download.
     *
     * Left behind: backups (the CRS's own database backups; the merged app
     * makes its own), livewire-tmp, logs, and public/ (leftover import files).
     */
    private function copyFiles(string $source): void
    {
        // The disk the CRS code reads them from (storage/app/private).
        $disk = rtrim(Storage::disk('local')->path(''), '\\/');

        $attachments = 0;
        if (is_dir($from = $source.'/private/program-discussions')) {
            File::copyDirectory($from, $disk.'/program-discussions');
            $attachments = count(File::allFiles($from));
        }

        $avatars = 0;
        $unknown = [];
        foreach (is_dir($source.'/private/user-avatars') ? File::directories($source.'/private/user-avatars') : [] as $folder) {
            $oldId = basename($folder);
            $newId = $this->userIds[$oldId] ?? null;

            if ($newId === null) {
                $unknown[] = $oldId;

                continue;
            }

            File::copyDirectory($folder, $disk.'/user-avatars/'.$newId);
            $avatars++;
        }

        $templates = 0;
        if (is_dir($from = $source.'/templates')) {
            File::copyDirectory($from, storage_path('app/templates'));
            $templates = count(File::files($from));
        }

        $this->line(sprintf('%-34s %d attachments, %d avatars, %d templates', 'files', $attachments, $avatars, $templates));

        if ($unknown !== []) {
            $this->warn('avatars left out, their CRS user is not in this backup: '.implode(', ', $unknown));
        }
    }

    public static function avatarPathFor(?string $path, string $oldId, int $newId): ?string
    {
        $prefix = "user-avatars/{$oldId}/";

        return $path !== null && str_starts_with($path, $prefix)
            ? "user-avatars/{$newId}/".substr($path, strlen($prefix))
            : $path;
    }

    private function mergeUsers(array $columns, array $rows): void
    {
        $index = array_flip($columns);
        $field = fn (array $row, string $column): ?string => isset($index[$column]) ? $row[$index[$column]] : null;
        $created = $matched = 0;

        foreach ($rows as $row) {
            $email = trim((string) $field($row, 'email'));
            $account = User::query()->whereRaw('lower(email) = ?', [mb_strtolower($email)])->first();

            $crs = [
                'name' => $field($row, 'name'),
                'email' => $email,
                'email_verified_at' => $field($row, 'email_verified_at'),
                'password' => $field($row, 'password'),
                'remember_token' => $field($row, 'remember_token'),
                'avatar_path' => $field($row, 'avatar_path'),
                'created_at' => $field($row, 'created_at'),
                'updated_at' => $field($row, 'updated_at'),
            ];

            if ($account === null) {
                // A raw insert: the password is already a hash, and the
                // model would hash it again.
                $id = (int) DB::table('users')->insertGetId($crs + ['role' => null]);
                $created++;
            } elseif ($account->role === null) {
                // A CRS-only account from an earlier import: the CRS is its source.
                DB::table('users')->where('id', $account->getKey())->update($crs);
                $id = (int) $account->getKey();
            } else {
                // Also a wells account: its sign-in stays as it is.
                if ($account->avatar_path === null && $crs['avatar_path'] !== null) {
                    DB::table('users')->where('id', $account->getKey())->update(['avatar_path' => $crs['avatar_path']]);
                }
                $id = (int) $account->getKey();
                $matched++;
            }

            $this->userIds[(string) $field($row, 'id')] = $id;

            // The CRS only shows an avatar whose path names the user's own id
            // (user-avatars/{id}/...), and the merge gives CRS users new ids.
            // Without this the avatar would silently disappear; --files moves
            // the folder to match.
            $path = $crs['avatar_path'];
            $moved = self::avatarPathFor($path, (string) $field($row, 'id'), $id);
            if ($path !== null && $moved !== $path) {
                DB::table('users')->where('id', $id)->where('avatar_path', $path)->update(['avatar_path' => $moved]);
            }
        }

        $this->line(sprintf('%-34s %6d rows (%d new, %d matched a wells account)', 'users', count($rows), $created, $matched));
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

        if (in_array($table, self::RENUMBER, true)) {
            $keep = array_values(array_diff($keep, ['id']));
        }
        $index = array_flip($columns);
        $nullable = $this->nullableColumns($target);
        $records = [];

        foreach ($rows as $row) {
            $record = [];

            foreach ($keep as $column) {
                $record[$column] = $row[$index[$column]] ?? null;
            }

            $record = $this->moveUsers($table, $record, $nullable);

            if ($record === null) {
                $this->orphans[$target] = ($this->orphans[$target] ?? 0) + 1;

                continue;
            }

            if ($table === 'activity_log') {
                $record['batch_uuid'] = self::IMPORT_BATCH;
            }

            $records[] = array_map($this->value(...), $record);
        }

        // Stay well under SQLite's and MySQL's bound-parameter limits.
        $chunk = max(1, intdiv(2000, max(1, count($keep))));

        foreach (array_chunk($records, $chunk) as $batch) {
            DB::table($target)->insert($batch);
        }

        $this->line(sprintf('%-34s %6d rows', $target, count($records)));
    }

    /**
     * Points the row's user columns at the merged accounts. When the CRS
     * user no longer exists, the column is cleared if it may be empty;
     * otherwise the row is left out (null), because its old id would now
     * name a different person.
     *
     * @param  array<string, string|null>  $record
     * @param  list<string>  $nullable
     * @return array<string, string|null>|null
     */
    private function moveUsers(string $table, array $record, array $nullable): ?array
    {
        $pairs = array_map(fn (string $column): array => [null, $column], self::USER_COLUMNS[$table] ?? []);
        array_push($pairs, ...(self::USER_MORPHS[$table] ?? []));

        foreach ($pairs as [$typeColumn, $idColumn]) {
            if (($record[$idColumn] ?? null) === null) {
                continue;
            }

            if ($typeColumn !== null && ($record[$typeColumn] ?? null) !== self::CRS_USER_CLASS) {
                continue;
            }

            $id = $this->userIds[(string) $record[$idColumn]] ?? null;

            if ($id !== null) {
                $record[$idColumn] = (string) $id;
            } elseif (in_array($idColumn, $nullable, true) && ($typeColumn === null || in_array($typeColumn, $nullable, true))) {
                $record[$idColumn] = null;

                if ($typeColumn !== null) {
                    $record[$typeColumn] = null;
                }
            } else {
                return null;
            }
        }

        return $record;
    }

    /** @return list<string> */
    private function nullableColumns(string $table): array
    {
        return collect(Schema::getColumns($table))
            ->filter(fn (array $column): bool => (bool) $column['nullable'])
            ->pluck('name')
            ->all();
    }

    /** CRS class names (morph types, notification classes) moved under App\Crs. */
    private function value(?string $value): ?string
    {
        if ($value === null || $value === self::CRS_USER_CLASS) {
            return $value;
        }

        if (str_starts_with($value, 'App\\') && ! str_starts_with($value, 'App\\Crs\\')) {
            return 'App\\Crs\\'.substr($value, 4);
        }

        return $value;
    }
}

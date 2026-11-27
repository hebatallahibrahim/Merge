<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Connection;
use PDO;
use Pdo\Sqlite;

/**
 * The CRS was written for MySQL and uses a few MySQL functions in raw SQL
 * (YEAR, RIGHT, FIELD). Production is MySQL, but local runs and the tests use
 * SQLite, so SQLite gets stand-ins with the same results. Nothing is
 * registered on MySQL.
 */
final class SqliteMysqlFunctions
{
    public static function register(Connection $connection): void
    {
        if ($connection->getDriverName() !== 'sqlite') {
            return;
        }

        $pdo = $connection->getPdo();

        $functions = [
            // YEAR('2026-08-12 06:58:04') = 2026
            'YEAR' => [static fn (?string $date): ?int => $date === null || $date === '' ? null : (int) substr($date, 0, 4), 1],
            // RIGHT('BM-2026-00042', 5) = '00042'
            'RIGHT' => [static fn (?string $value, int $length): ?string => $value === null ? null : ($length <= 0 ? '' : mb_substr($value, -$length)), 2],
            // FIELD(x, a, b, c): 1-based position of x in the list, 0 if absent.
            'FIELD' => [static function (mixed $needle, mixed ...$list): int {
                foreach ($list as $i => $item) {
                    if ((string) $item === (string) $needle) {
                        return $i + 1;
                    }
                }

                return 0;
            }, -1],
        ];

        foreach ($functions as $name => [$callback, $arguments]) {
            if ($pdo instanceof Sqlite) {
                $pdo->createFunction($name, $callback, $arguments, PDO::SQLITE_DETERMINISTIC);
            } else {
                $pdo->sqliteCreateFunction($name, $callback, $arguments, PDO::SQLITE_DETERMINISTIC);
            }
        }
    }
}

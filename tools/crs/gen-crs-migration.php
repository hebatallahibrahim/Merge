<?php

// Turns the CRS dump's CREATE TABLE statements into Blueprint code.
// Usage: php gen-crs-migration.php <schema.sql>  (prints PHP to stdout)

declare(strict_types=1);

$sql = file_get_contents($argv[1]);

$rename = ['projects' => 'crs_projects', 'users' => 'crs_users'];

// Domain tables, in foreign-key order.
$order = [
    'users', 'partners', 'beneficiary_types', 'goals', 'categories', 'donation_categories',
    'country_states', 'country_cities', 'projects', 'beneficiary_project', 'goal_project',
    'nationality_project', 'program_comments', 'comment_attachments', 'comment_mentions',
    'program_discussion_subscriptions', 'report_histories', 'saved_report_types',
    'activity_log', 'imports', 'exports', 'failed_import_rows',
];

preg_match_all('/CREATE TABLE `(\w+)` \((.*?)\n\) ENGINE/s', $sql, $m, PREG_SET_ORDER);
$tables = [];
foreach ($m as $t) {
    $tables[$t[1]] = array_map('trim', explode("\n", trim($t[2])));
}

$mapName = function (string $name) use ($rename): string {
    foreach ($rename as $from => $to) {
        if (str_starts_with($name, $from.'_')) {
            return $to.substr($name, strlen($from));
        }
    }

    return $name;
};

$fmtDefault = function (string $d): string {
    if (preg_match("/^'(.*)'$/", $d, $mm)) {
        return var_export($mm[1], true);
    }
    if (is_numeric($d)) {
        return (string) (str_contains($d, '.') ? (float) $d : (int) $d);
    }

    throw new RuntimeException("default $d");
};

$out = '';
foreach ($order as $table) {
    $lines = $tables[$table] ?? throw new RuntimeException("missing $table");
    $name = $rename[$table] ?? $table;
    $out .= "        Schema::create('$name', function (Blueprint \$table): void {\n";
    $cols = [];
    foreach ($lines as $l) {
        $l = rtrim($l, ',');
        if (preg_match('/^`(\w+)` (.*)$/', $l, $c)) {
            $cols[$c[1]] = $c[2];
        }
    }
    $hasTimestamps = isset($cols['created_at'], $cols['updated_at']);

    foreach ($cols as $col => $def) {
        $nullable = ! str_contains($def, 'NOT NULL');
        $default = null;
        if (preg_match("/DEFAULT ('[^']*'|[\d.]+|current_timestamp\(\))/", $def, $dm) && $dm[1] !== 'NULL') {
            $default = $dm[1];
        }
        if ($col === 'id' && str_contains($def, 'AUTO_INCREMENT')) {
            $out .= "            \$table->id();\n";

            continue;
        }
        if ($col === 'id' && str_starts_with($def, 'char(36)')) {
            $out .= "            \$table->uuid('id')->primary();\n";

            continue;
        }
        if ($hasTimestamps && $col === 'created_at') {
            $out .= "            \$table->timestamps();\n";

            continue;
        }
        if ($hasTimestamps && $col === 'updated_at') {
            continue;
        }
        if ($col === 'deleted_at') {
            $out .= "            \$table->softDeletes();\n";

            continue;
        }
        if ($col === 'tenant_id') {
            // Inert since the client runs Baitulmaal only; kept so the
            // ported tenant checks still have a column to read.
            $out .= "            \$table->string('tenant_id')->nullable();\n";

            continue;
        }

        $type = match (true) {
            (bool) preg_match('/^bigint\(\d+\) unsigned/', $def) => "unsignedBigInteger('$col')",
            (bool) preg_match('/^int\(\d+\) unsigned/', $def) => "unsignedInteger('$col')",
            (bool) preg_match('/^int\(\d+\)/', $def) => "integer('$col')",
            (bool) preg_match('/^tinyint\(1\)/', $def) => "boolean('$col')",
            (bool) preg_match('/^tinyint\(\d+\) unsigned/', $def) => "unsignedTinyInteger('$col')",
            (bool) preg_match('/^varchar\((\d+)\)/', $def, $vm) => $vm[1] === '255' ? "string('$col')" : "string('$col', {$vm[1]})",
            (bool) preg_match('/^char\((\d+)\)/', $def, $vm) => "char('$col', {$vm[1]})",
            (bool) preg_match('/^decimal\((\d+),(\d+)\)/', $def, $vm) => "decimal('$col', {$vm[1]}, {$vm[2]})",
            str_starts_with($def, 'double') => "double('$col')",
            str_starts_with($def, 'longtext') && str_contains($def, 'json_valid') => "json('$col')",
            str_starts_with($def, 'longtext') => "longText('$col')",
            str_starts_with($def, 'mediumtext') => "mediumText('$col')",
            str_starts_with($def, 'text') => "text('$col')",
            str_starts_with($def, 'timestamp') => "timestamp('$col')",
            str_starts_with($def, 'date') => "date('$col')",
            (bool) preg_match("/^enum\((.*?)\)/", $def, $vm) => "enum('$col', [".str_replace(',', ', ', $vm[1]).'])',
            default => throw new RuntimeException("$table.$col: $def"),
        };
        $mods = '';
        if ($nullable) {
            $mods .= '->nullable()';
        }
        if ($default === 'current_timestamp()') {
            $mods .= '->useCurrent()';
        } elseif ($default !== null) {
            $mods .= '->default('.$fmtDefault($default).')';
        }
        $out .= "            \$table->$type$mods;\n";
    }

    foreach ($lines as $l) {
        $l = rtrim($l, ',');
        if (preg_match('/^UNIQUE KEY `(\w+)` \((.*)\)$/', $l, $k)) {
            $out .= "            \$table->unique([".preg_replace('/`(\w+)`/', "'$1'", $k[2])."], '".$mapName($k[1])."');\n";
        } elseif (preg_match('/^KEY `(\w+)` \((.*)\)$/', $l, $k)) {
            // Foreign-key indexes come with the constraint; prefix-length
            // indexes on TEXT columns don't port to SQLite.
            if (str_ends_with($k[1], '_foreign') || str_contains($k[2], '(')) {
                continue;
            }
            $out .= "            \$table->index([".preg_replace('/`(\w+)`/', "'$1'", $k[2])."], '".$mapName($k[1])."');\n";
        } elseif (preg_match('/^CONSTRAINT `(\w+)` FOREIGN KEY \(`(\w+)`\) REFERENCES `(\w+)` \(`(\w+)`\)(.*)$/', $l, $f)) {
            if ($f[3] === 'tenants') {
                continue;
            }
            $on = $rename[$f[3]] ?? $f[3];
            $action = str_contains($f[5], 'ON DELETE CASCADE') ? '->cascadeOnDelete()' : (str_contains($f[5], 'ON DELETE SET NULL') ? '->nullOnDelete()' : '');
            $out .= "            \$table->foreign('{$f[2]}', '".$mapName($f[1])."')->references('{$f[4]}')->on('$on')$action;\n";
        }
    }
    $out .= "        });\n\n";
}

echo $out;

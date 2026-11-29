<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);

// Generate SQL offline for phpMyAdmin. The source archive is read-only.
try {
    if ($argc !== 3 || !is_dir($argv[1])) {
        throw new RuntimeException('Usage: php st-migrate-json.php <backup/data> <new-output.sql>');
    }
    $root = realpath($argv[1]);
    $rows = [];
    $seen = [];
    $counts = ['active' => 0, 'deleted' => 0, 'review' => 0];
    $sqlText = static fn(string $value): string => "CONVERT(UNHEX('" . bin2hex($value) . "') USING utf8mb4)";
    foreach (['active' => $root, 'deleted' => $root . '/.deleted'] as $scope => $folder) {
        if (!is_dir($folder)) continue;
        $files = glob($folder . '/*.json');
        if ($files === false) throw new RuntimeException('Archive directory cannot be read.');
        foreach ($files as $file) {
            if (is_link($file)) throw new RuntimeException('Unexpected symlink: ' . basename($file));
            $raw = file_get_contents($file);
            if ($raw === false) throw new RuntimeException('Cannot read ' . basename($file));
            try {
                $record = json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new RuntimeException('Invalid JSON: ' . basename($file));
            }
            $legacy = $record->id ?? null;
            $data = $record->data ?? null;
            if (!is_string($legacy) || !preg_match('/^[A-Za-z0-9_-]{1,100}$/D', $legacy) || !$data instanceof stdClass) {
                throw new RuntimeException('Invalid offer structure: ' . basename($file));
            }
            $id = preg_match('/^[a-f0-9]{32}$/D', $legacy) ? $legacy : substr(hash('sha256', "legacy\0" . $legacy), 0, 32);
            if (isset($seen[$id])) throw new RuntimeException('Duplicate archive identity: ' . basename($file));
            $seen[$id] = true;
            $workspace = $record->workspace ?? null;
            if (!is_string($workspace) || !preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/D', $workspace)) {
                $workspace = null;
                $counts['review']++;
            }
            $date = $record->createdAt ?? $data->savedAt ?? null;
            $modified = filemtime($file);
            $created = is_string($date) && preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d+)?(?:Z|[+-]\d\d:\d\d)$/D', $date)
                ? strtotime($date) : false;
            $createdAt = gmdate('Y-m-d H:i:s', $created === false ? ($modified ?: 0) : $created);
            $deletedAt = $scope === 'deleted' ? $sqlText(gmdate('Y-m-d H:i:s', $modified ?: 0)) : 'NULL';
            $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $workspaceSql = $workspace === null ? 'NULL' : $sqlText($workspace);
            $createdSql = $sqlText($createdAt);
            $rows[] = 'INSERT INTO offers (id, workspace, data_json, created_at, updated_at, deleted_at, legacy_id) VALUES ('
                . "UNHEX('$id'), $workspaceSql, " . $sqlText($json) . ", $createdSql, $createdSql, $deletedAt, "
                . $sqlText($legacy) . ');';
            $counts[$scope]++;
        }
    }
    umask(0077);
    $out = fopen($argv[2], 'x');
    if ($out === false) throw new RuntimeException('Output must be a new file.');
    try {
        $sql = "START TRANSACTION;\n" . implode("\n", $rows) . "\nCOMMIT;\n";
        if (fwrite($out, $sql) !== strlen($sql) || !fflush($out)) throw new RuntimeException('Output incomplete. Discard it.');
    } finally {
        fclose($out);
    }
    printf("Active: %d | Deleted: %d | Workspace review: %d | Customer assignment pending: %d\n",
        $counts['active'], $counts['deleted'], $counts['review'], count($rows));
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}

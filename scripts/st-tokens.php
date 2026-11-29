<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

function fail(string $message): never {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function private_root(string $path): string {
    $root = realpath($path);
    if ($root === false || !is_dir($root) || is_link($path)
        || basename($root) !== 'probiyom-st' || basename(dirname($root)) !== 'private') {
        throw new RuntimeException('Expected an existing private/probiyom-st directory.');
    }
    return $root;
}

function read_tokens(string $file): array {
    if (!file_exists($file)) return [];
    if (is_link($file) || !is_file($file)) throw new RuntimeException('Invalid token store.');
    $raw = file_get_contents($file);
    $decoded = $raw === false ? null : json_decode($raw);
    if (!$decoded instanceof stdClass || json_last_error() !== JSON_ERROR_NONE) throw new RuntimeException('Invalid token store JSON.');
    $tokens = get_object_vars($decoded);
    foreach ($tokens as $id => $record) {
        if (!preg_match('/^[a-f0-9]{16}$/D', (string)$id) || !is_object($record)) {
            throw new RuntimeException('Invalid token record; refusing to modify store.');
        }
        $record = get_object_vars($record);
        $keys = array_keys($record); sort($keys);
        if ($keys !== ['active', 'createdAt', 'role', 'sha256', 'workspace']
            || !is_string($record['workspace']) || !preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/D', $record['workspace'])
            || !in_array($record['role'], ['employee', 'admin'], true)
            || !is_string($record['sha256']) || !preg_match('/^[a-f0-9]{64}$/D', $record['sha256'])
            || !is_bool($record['active']) || !is_string($record['createdAt'])
            || !preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/D', $record['createdAt'])) {
            throw new RuntimeException('Invalid token record; refusing to modify store.');
        }
        $tokens[$id] = $record;
    }
    return $tokens;
}

function write_tokens(string $file, array $tokens): void {
    $temp = $file . '.tmp-' . bin2hex(random_bytes(6));
    $json = json_encode((object)$tokens, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    $handle = fopen($temp, 'x');
    if ($handle === false) throw new RuntimeException('Cannot create temporary token store.');
    try {
        if (!chmod($temp, 0600) || fwrite($handle, $json) !== strlen($json) || !fflush($handle)) {
            throw new RuntimeException('Cannot write token store.');
        }
    } catch (Throwable $error) {
        fclose($handle);
        @unlink($temp);
        throw $error;
    }
    fclose($handle);
    if (!rename($temp, $file)) { unlink($temp); throw new RuntimeException('Cannot atomically replace token store.'); }
    @chmod($file, 0600);
}

try {
    umask(0077);
    $command = $argv[1] ?? '';
    $root = private_root($argv[2] ?? '');
    $store = $root . DIRECTORY_SEPARATOR . 'tokens.json';
    $lockPath = $root . DIRECTORY_SEPARATOR . '.tokens.lock';
    if (is_link($lockPath)) throw new RuntimeException('Invalid token lock file.');
    $lock = fopen($lockPath, 'c');
    if ($lock === false || !chmod($lockPath, 0600) || !flock($lock, LOCK_EX)) throw new RuntimeException('Cannot lock token store.');
    try {
        $tokens = read_tokens($store);
        if ($command === 'issue' && ($argc = count($argv)) >= 4 && $argc <= 5) {
            $workspace = $argv[3];
            $role = $argv[4] ?? 'employee';
            if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/D', $workspace) || !in_array($role, ['employee', 'admin'], true)) {
                throw new RuntimeException('Invalid workspace slug or role.');
            }
            do { $id = bin2hex(random_bytes(8)); } while (isset($tokens[$id]));
            $raw = $id . '.' . bin2hex(random_bytes(32));
            $tokens[$id] = ['workspace' => $workspace, 'role' => $role, 'sha256' => hash('sha256', $raw), 'active' => true, 'createdAt' => gmdate('Y-m-d\TH:i:s\Z')];
            write_tokens($store, $tokens);
            echo $raw . PHP_EOL;
        } elseif ($command === 'revoke' && count($argv) === 4) {
            $id = $argv[3];
            if (!preg_match('/^[a-f0-9]{16}$/D', $id) || !isset($tokens[$id])) throw new RuntimeException('Unknown token ID.');
            $tokens[$id]['active'] = false;
            write_tokens($store, $tokens);
            echo "revoked\n";
        } elseif ($command === 'list' && count($argv) === 3) {
            $safe = [];
            foreach ($tokens as $id => $r) $safe[$id] = ['workspace' => $r['workspace'], 'role' => $r['role'], 'active' => $r['active'], 'createdAt' => $r['createdAt']];
            echo json_encode((object)$safe, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
        } else {
            throw new RuntimeException('Usage: php st-tokens.php issue <private-root> <workspace-slug> [employee|admin] | revoke <private-root> <internal-id> | list <private-root>');
        }
    } finally { flock($lock, LOCK_UN); fclose($lock); }
} catch (Throwable $error) { fail($error->getMessage()); }

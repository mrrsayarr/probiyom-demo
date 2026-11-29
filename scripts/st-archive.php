<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

function abort_archive(string $message): never {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function archive_files(string $directory): array {
    $files = glob($directory . '/*.json');
    if ($files === false) throw new RuntimeException('Arşiv listelenemedi.');
    foreach ($files as $file) {
        $id = pathinfo($file, PATHINFO_FILENAME);
        if (is_link($file) || !is_file($file)) throw new RuntimeException('Arşivde geçersiz teklif dosyası var.');
        $record = json_decode((string) file_get_contents($file), true);
        if (!preg_match('/^[A-Za-z0-9_-]{1,100}$/D', $id) || !is_array($record)
            || ($record['id'] ?? null) !== $id || !is_array($record['data'] ?? null)) {
            throw new RuntimeException('Arşivde geçersiz teklif dosyası var.');
        }
    }
    return $files;
}

function copy_archive(array $files, string $target): void {
    if (file_exists($target) || is_link($target)) throw new RuntimeException('Hedef zaten var; üzerine yazılmadı.');
    $staging = $target . '.tmp-' . bin2hex(random_bytes(6));
    if (!mkdir($staging, 0700)) throw new RuntimeException('Geçici klasör oluşturulamadı.');
    try {
        foreach ($files as $file) {
            if (!copy($file, $staging . '/' . basename($file))) throw new RuntimeException('Teklif kopyalanamadı.');
        }
        if (file_exists($target) || is_link($target) || !rename($staging, $target)) {
            throw new RuntimeException('Arşiv hedefe taşınamadı.');
        }
    } finally {
        if (is_dir($staging)) {
            foreach (glob($staging . '/*.json') ?: [] as $file) unlink($file);
            rmdir($staging);
        }
    }
}

$command = $argv[1] ?? 'backup';
$private = realpath($argv[2] ?? __DIR__);
if (!in_array($command, ['backup','restore'], true) || $private === false
    || basename($private) !== 'probiyom-st' || basename(dirname($private)) !== 'private') {
    abort_archive('Kullanım: php st-archive.php backup|restore /.../private/probiyom-st [yedek-dizini]');
}
umask(0077);
$data = $private . '/data';
try {
    if ($command === 'backup') {
        if (!is_dir($data) || is_link($data)) throw new RuntimeException('Arşiv klasörü bulunamadı.');
        $backups = $private . '/backups';
        if (is_link($backups) || (!is_dir($backups) && !mkdir($backups, 0700))) {
            throw new RuntimeException('Özel yedek klasörü oluşturulamadı.');
        }
        $lock = fopen($data . '/.write.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_SH)) throw new RuntimeException('Arşiv kilitlenemedi.');
        try {
            $target = $backups . '/' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4));
            copy_archive(archive_files($data), $target);
            echo $target . PHP_EOL;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    } else {
        $snapshot = realpath($argv[3] ?? '');
        if ($snapshot === false || !is_dir($snapshot)
            || basename(dirname($snapshot)) !== 'backups'
            || basename(dirname($snapshot, 2)) !== 'probiyom-st'
            || basename(dirname($snapshot, 3)) !== 'private') {
            throw new RuntimeException('Geçerli bir özel teklif yedeği seçin.');
        }
        copy_archive(archive_files($snapshot), $data);
        echo $data . PHP_EOL;
    }
} catch (RuntimeException $error) {
    abort_archive($error->getMessage());
}

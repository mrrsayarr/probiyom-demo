<?php
declare(strict_types=1);

require __DIR__ . '/st-pdo.php';

$path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'probiyom-st-config-test-' . bin2hex(random_bytes(8));
if (!mkdir($path, 0700)) {
    throw new RuntimeException('Test directory could not be created.');
}
try {
    try {
        stOpenDatabase($path);
        throw new RuntimeException('Missing configuration was accepted.');
    } catch (RuntimeException $error) {
        if ($error->getMessage() !== 'Veritabanı yapılandırması bulunamadı.') {
            throw $error;
        }
    }
    copy(__DIR__ . '/st-db-config.example.php', $path . '/database.php');
    try {
        stOpenDatabase($path);
        throw new RuntimeException('Example password was accepted.');
    } catch (RuntimeException $error) {
        if ($error->getMessage() !== 'Veritabanı yapılandırması geçersiz.') {
            throw $error;
        }
    }
    echo "PASS: missing and example database configurations fail closed.\n";
} finally {
    if (file_exists($path . '/database.php')) {
        unlink($path . '/database.php');
    }
    rmdir($path);
}

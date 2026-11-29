<?php
declare(strict_types=1);

/** Read the private configuration and open a MariaDB connection. */
function stOpenDatabase(string $privateRoot): PDO
{
    $root = realpath($privateRoot);
    $file = $root === false ? false : realpath($root . DIRECTORY_SEPARATOR . 'database.php');
    if ($root === false || $file === false || dirname($file) !== $root || !is_file($file)) {
        throw new RuntimeException('Veritabanı yapılandırması bulunamadı.');
    }
    $config = require $file;
    if (!is_array($config) || !isset($config['host'], $config['port'], $config['database'], $config['username'], $config['password'])
        || !is_string($config['host']) || !preg_match('/^[A-Za-z0-9.:-]+$/D', $config['host'])
        || !is_int($config['port']) || $config['port'] < 1 || $config['port'] > 65535
        || !is_string($config['database']) || !preg_match('/^[A-Za-z0-9_]+$/D', $config['database'])
        || !is_string($config['username']) || $config['username'] === ''
        || !is_string($config['password']) || $config['password'] === '' || $config['password'] === 'REPLACE_IN_PRIVATE_FILE') {
        throw new RuntimeException('Veritabanı yapılandırması geçersiz.');
    }
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $config['host'], $config['port'], $config['database']);
    $pdo = new PDO($dsn, $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec("SET time_zone = '+00:00'");
    return $pdo;
}

function stRevokeShares(PDO $db, string $id): void {
    $query = $db->prepare('UPDATE offer_share_links SET revoked_at = UTC_TIMESTAMP() WHERE offer_id = UNHEX(?) AND revoked_at IS NULL');
    $query->execute([$id]);
}

function stCreateShare(PDO $db, string $id, int $days): string {
    $secret = bin2hex(random_bytes(32));
    $expiry = gmdate('Y-m-d H:i:s', time() + $days * 86400);
    $query = $db->prepare('INSERT INTO offer_share_links (id, offer_id, token_hash, created_at, expires_at) VALUES (UNHEX(?), UNHEX(?), UNHEX(?), UTC_TIMESTAMP(), ?)');
    $query->execute([bin2hex(random_bytes(16)), $id, hash('sha256', $secret), $expiry]);
    return $secret;
}

function quote_number($value, float $minimum = 0, float $maximum = 1e16): bool {
    return (is_int($value) || is_float($value) || is_string($value)) && is_numeric($value)
        && is_finite((float)$value) && (float)$value >= $minimum && (float)$value <= $maximum;
}
function valid_quote($data): bool {
    if (!is_array($data) || !is_array($data['cart'] ?? null) || !array_is_list($data['cart']) || !$data['cart']) return false;
    if (!in_array($data['currency'] ?? 'EUR', ['EUR','TRY'], true) || !in_array($data['grandTotalCurrency'] ?? 'EUR', ['EUR','TRY'], true)) return false;
    foreach (['teklifNo','teklifTarihi','gecerlilikTarihi','odemeKosulu','ozelOdemeText','musteriFirma','musteriYetkili','musteriAdres','musteriVergi','musteriIletisim','teklifNot','dosyaAdi','savedAt'] as $field) {
        if (isset($data[$field]) && (!is_string($data[$field]) || strlen($data[$field]) > 16384)) return false;
    }
    foreach (['grandTotal','kur','kdvOrani','indirimYuzde','indirimTutar'] as $field) {
        if (isset($data[$field]) && $data[$field] !== '' && !quote_number($data[$field])) return false;
    }
    if (isset($data['kdvDahil']) && !is_bool($data['kdvDahil'])) return false;
    if (isset($data['totals'])) {
        if (!is_array($data['totals'])) return false;
        foreach ($data['totals'] as $amount) if (!quote_number($amount)) return false;
    }
    foreach ($data['cart'] as $item) {
        if (!is_array($item) || !is_string($item['name'] ?? null) || trim($item['name']) === ''
            || !quote_number($item['qty'] ?? null, 1) || !quote_number($item['priceExcl'] ?? null)
            || !quote_number($item['priceIncl'] ?? null) || !in_array($item['qtyType'] ?? 'adet', ['adet','koli'], true)
            || !quote_number($item['cartonQty'] ?? 1, 1)) return false;
        foreach (['code','name','unit','lid'] as $field) {
            if (isset($item[$field]) && (!is_string($item[$field]) || strlen($item[$field]) > 4096)) return false;
        }
        if (isset($item['discount']) && $item['discount'] !== '' && !quote_number($item['discount'], 0, 100)) return false;
    }
    return true;
}

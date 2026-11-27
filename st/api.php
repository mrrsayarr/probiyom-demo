<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Vary: Origin');
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && !in_array($origin, ['https://probiyom.com', 'https://www.probiyom.com', 'http://127.0.0.1:7084', 'null'], true)) {
    http_response_code(403); exit;
}
if ($origin !== '') header('Access-Control-Allow-Origin: ' . $origin);
header('Access-Control-Allow-Headers: Content-Type, X-Api-Key, X-Delete-Key');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }
function out(array $data, int $status = 200): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
// The private directory is a sibling of httpdocs, never part of the deployed tree.
$private = realpath(dirname(__DIR__, 2) . '/private/probiyom-st');
$webroot = realpath(dirname(__DIR__));
if ($private !== false) $private = str_replace('\\', '/', $private);
if ($webroot !== false) $webroot = str_replace('\\', '/', $webroot);
if ($private === false || $webroot === false || str_starts_with($private . '/', $webroot . '/')) {
    out(['ok'=>false, 'error'=>'Sunucu yapılandırması eksik.'], 503);
}
$configPath = realpath($private . '/config.json');
$dataDir = realpath($private . '/data');
if ($configPath !== false) $configPath = str_replace('\\', '/', $configPath);
if ($dataDir !== false) $dataDir = str_replace('\\', '/', $dataDir);
if ($configPath === false || $dataDir === false || !str_starts_with($configPath, $private . '/') || !str_starts_with($dataDir . '/', $private . '/') || !is_writable($dataDir)) {
    out(['ok'=>false, 'error'=>'Sunucu yapılandırması eksik.'], 503);
}
$config = json_decode((string) @file_get_contents($configPath), true);
$hash = is_array($config) ? ($config['key_sha256'] ?? '') : '';
if (!is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D', $hash)) out(['ok'=>false, 'error'=>'Sunucu yapılandırması eksik.'], 503);
$key = $_SERVER['HTTP_X_API_KEY'] ?? '';
if (!is_string($key) || strlen($key) < 32 || !hash_equals($hash, hash('sha256', $key))) out(['ok'=>false, 'error'=>'Erişim anahtarı hatalı veya eksik.'], 401);
$method = $_SERVER['REQUEST_METHOD'] ?? '';
$action = $_GET['action'] ?? '';
if (!is_string($action)) out(['ok'=>false, 'error'=>'Geçersiz işlem.'], 400);
$deleteHash = $config['delete_key_sha256'] ?? null;
$deleteEnabled = is_string($deleteHash) && preg_match('/^[a-f0-9]{64}$/D', $deleteHash) && !hash_equals($hash, $deleteHash);
if (!in_array($action, ['ping','list','get','save','delete'], true)) out(['ok'=>false, 'error'=>'Bilinmeyen işlem.'], 400);
if ($method !== (in_array($action, ['save','delete'], true) ? 'POST' : 'GET')) out(['ok'=>false, 'error'=>'Geçersiz yöntem.'], 405);
if ($action === 'delete') {
    $deleteKey = $_SERVER['HTTP_X_DELETE_KEY'] ?? '';
    if (!$deleteEnabled || !is_string($deleteKey) || strlen($deleteKey) < 32 || !hash_equals($deleteHash, hash('sha256', $deleteKey))) {
        out(['ok'=>false, 'error'=>'Silme anahtarı hatalı veya sunucuda silme kapalı.'], 403);
    }
}
function valid_id($id): bool { return is_string($id) && preg_match('/^[A-Za-z0-9_-]{1,100}$/D', $id) === 1; }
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
function read_record(string $path, bool $with_revision = false): ?array {
    $raw = @file_get_contents($path);
    if ($raw === false) return null;
    $data = json_decode($raw, true);
    if (!is_array($data) || !valid_id($data['id'] ?? null) || !is_array($data['data'] ?? null)) return null;
    if ($with_revision) $data['revision'] = hash('sha256', $raw);
    return $data;
}
if ($action === 'ping' || $action === 'list') {
    $files = glob($dataDir . '/*.json');
    if ($files === false) out(['ok'=>false, 'error'=>'Kayıtlar okunamadı.'], 500);
    if ($action === 'ping') out(['ok'=>true, 'count'=>count($files)]);
    $records = [];
    $summary = ($_GET['summary'] ?? '') === '1';
    foreach ($files as $file) { $rec = read_record($file, $summary && $deleteEnabled); if ($rec !== null) $records[] = $rec; }
    $saved_at = fn(array $record): string => is_string($record['data']['savedAt'] ?? null) ? $record['data']['savedAt'] : '';
    usort($records, fn($a, $b) => strcmp($saved_at($b), $saved_at($a)));
    if ($summary) {
        $fields = array_flip(['teklifNo','musteriFirma','teklifTarihi','savedAt','grandTotal','grandTotalCurrency','currency']);
        foreach ($records as &$record) {
            $cart = $record['data']['cart'] ?? [];
            $record['data'] = array_intersect_key($record['data'], $fields);
            $record['data']['cartCount'] = is_array($cart) ? count($cart) : 0;
        }
        unset($record);
    }
    out(['ok'=>true, 'records'=>$records, 'deleteEnabled'=>$deleteEnabled]);
}
if ($action === 'get') {
    $id = $_GET['id'] ?? '';
    if (!valid_id($id)) out(['ok'=>false, 'error'=>'Geçersiz kayıt kimliği.'], 400);
    $rec = read_record($dataDir . '/' . $id . '.json', true);
    if ($rec === null) out(['ok'=>false, 'error'=>'Kayıt bulunamadı.'], 404);
    out(['ok'=>true, 'record'=>$rec]);
}
$raw = file_get_contents('php://input', false, null, 0, 1048577);
if ($raw === false || strlen($raw) > 1048576) out(['ok'=>false, 'error'=>'İstek çok büyük veya okunamadı.'], 413);
$body = json_decode($raw, true);
$deletedDir = $dataDir . '/.deleted';
if ($action === 'delete') {
    $id = $body['id'] ?? null;
    $revision = $body['revision'] ?? null;
    if (!valid_id($id) || !is_string($revision) || !preg_match('/^[a-f0-9]{64}$/D', $revision)) {
        out(['ok'=>false, 'error'=>'Geçersiz teklif kimliği veya sürümü.'], 400);
    }
    $lock = @fopen($dataDir . '/.write.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) out(['ok'=>false, 'error'=>'Kayıt kilitlenemedi.'], 500);
    $file = $dataDir . '/' . $id . '.json';
    $target = $deletedDir . '/' . $id . '.json';
    if (!is_file($file) || @hash_file('sha256', $file) !== $revision || file_exists($target)) {
        out(['ok'=>false, 'error'=>'Teklif değişmiş veya zaten silinmiş. Listeyi yenileyin.'], 409);
    }
    if (is_link($deletedDir) || (!is_dir($deletedDir) && !@mkdir($deletedDir, 0700)) || !@rename($file, $target)) {
        out(['ok'=>false, 'error'=>'Teklif silinenler klasörüne taşınamadı.'], 500);
    }
    out(['ok'=>true]);
}
if (!is_array($body) || !valid_quote($body['data'] ?? null)) out(['ok'=>false, 'error'=>'Teklif alanları veya ürün satırları geçersiz.'], 400);
$id = $body['id'] ?? null;
$revision = $body['revision'] ?? null;
$createOnly = ($body['createOnly'] ?? false) === true;
if (($id !== null && !valid_id($id)) || ($createOnly && $id === null)) out(['ok'=>false, 'error'=>'Geçersiz teklif kimliği.'], 400);
if ($revision !== null && ($id === null || !is_string($revision) || !preg_match('/^[a-f0-9]{64}$/D', $revision))) {
    out(['ok'=>false, 'error'=>'Geçersiz teklif sürümü.'], 400);
}
$lock = @fopen($dataDir . '/.write.lock', 'c');
if ($lock === false || !flock($lock, LOCK_EX)) out(['ok'=>false, 'error'=>'Kayıt kilitlenemedi.'], 500);
if ($id === null) {
    do { $id = bin2hex(random_bytes(16)); } while (file_exists($dataDir . '/' . $id . '.json') || file_exists($deletedDir . '/' . $id . '.json'));
}
$path = $dataDir . '/' . $id . '.json';
if (file_exists($deletedDir . '/' . $id . '.json')) out(['ok'=>false, 'error'=>'Silinen teklif yeniden kaydedilemez. Yeni teklif açın.'], 409);
if ($createOnly && file_exists($path)) out(['ok'=>false, 'error'=>'Bu kimlikle ortak kayıt zaten var; aktarım yapılmadı.'], 409);
if ($revision !== null && @hash_file('sha256', $path) !== $revision) {
    out(['ok'=>false, 'error'=>'Teklif başka bir oturumda değişti. Arşivdeki güncel kaydı açın.'], 409);
}
$data = $body['data'];
$data['id'] = $id;
$json = json_encode(['id'=>$id, 'data'=>$data], JSON_UNESCAPED_UNICODE);
if ($json === false) out(['ok'=>false, 'error'=>'Kayıt kodlanamadı.'], 400);
$tmp = tempnam($dataDir, '.record-');
if ($tmp === false || @file_put_contents($tmp, $json) !== strlen($json) || !@rename($tmp, $path)) {
    if ($tmp !== false) @unlink($tmp);
    out(['ok'=>false, 'error'=>'Kayıt yazılamadı.'], 500);
}
flock($lock, LOCK_UN); fclose($lock);
out(['ok'=>true, 'id'=>$id, 'revision'=>hash('sha256', $json)]);

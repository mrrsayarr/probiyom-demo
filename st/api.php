<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Vary: Origin');
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && !in_array($origin, ['https://probiyom.com', 'https://www.probiyom.com', 'http://127.0.0.1:7084'], true)) {
    http_response_code(403); exit;
}
if ($origin !== '') header('Access-Control-Allow-Origin: ' . $origin);
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
function out(array $data, int $status = 200): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
if (PHP_SAPI !== 'cli-server' && !in_array(strtolower($_SERVER['HTTPS'] ?? ''), ['on','1'], true)) {
    out(['ok'=>false, 'error'=>'HTTPS bağlantısı gerekli.'], 403);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }
// The private directory is a sibling of httpdocs, never part of the deployed tree.
$private = realpath(dirname(__DIR__, 2) . '/private/probiyom-st');
$webroot = realpath(dirname(__DIR__));
if ($private !== false) $private = str_replace('\\', '/', $private);
if ($webroot !== false) $webroot = str_replace('\\', '/', $webroot);
if ($private === false || $webroot === false || str_starts_with($private . '/', $webroot . '/')) {
    out(['ok'=>false, 'error'=>'Sunucu yapılandırması eksik.'], 503);
}
$configPath = realpath($private . '/tokens.json');
$dataDir = realpath($private . '/data');
if ($configPath !== false) $configPath = str_replace('\\', '/', $configPath);
if ($dataDir !== false) $dataDir = str_replace('\\', '/', $dataDir);
if ($configPath === false || $dataDir === false || !str_starts_with($configPath, $private . '/') || !str_starts_with($dataDir . '/', $private . '/') || !is_writable($dataDir)) {
    out(['ok'=>false, 'error'=>'Sunucu yapılandırması eksik.'], 503);
}
$tokens = json_decode((string) @file_get_contents($configPath), true);
if (!is_array($tokens)) out(['ok'=>false, 'error'=>'Erişim yapılandırması okunamadı.'], 503);
$header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
if (!preg_match('/^Bearer (([a-f0-9]{16})\.[a-f0-9]{64})$/iD', $header, $matches)) {
    out(['ok'=>false, 'error'=>'Erişim tokenı hatalı, eksik veya iptal edilmiş.'], 401);
}
$access = $tokens[$matches[2]] ?? [];
$digest = $access['sha256'] ?? '';
$hasDigest = is_string($digest) && preg_match('/^[a-f0-9]{64}$/D', $digest);
$matchesDigest = hash_equals($hasDigest ? $digest : str_repeat('0', 64), hash('sha256', $matches[1]));
$workspace = $access['workspace'] ?? null;
$role = $access['role'] ?? null;
if (!$hasDigest || !$matchesDigest || ($access['active'] ?? null) !== true || !is_string($workspace)
    || !preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/D', $workspace) || !in_array($role, ['employee','admin'], true)) {
    out(['ok'=>false, 'error'=>'Erişim tokenı hatalı, eksik veya iptal edilmiş.'], 401);
}
$admin = $role === 'admin';
$method = $_SERVER['REQUEST_METHOD'] ?? '';
$action = $_GET['action'] ?? '';
if (!is_string($action)) out(['ok'=>false, 'error'=>'Geçersiz işlem.'], 400);
if (!in_array($action, ['ping','list','get','save','delete'], true)) out(['ok'=>false, 'error'=>'Bilinmeyen işlem.'], 400);
if ($method !== (in_array($action, ['save','delete'], true) ? 'POST' : 'GET')) out(['ok'=>false, 'error'=>'Geçersiz yöntem.'], 405);
if ($admin && in_array($action, ['save','delete'], true)) {
    out(['ok'=>false, 'error'=>'Yönetici tokenı salt okunurdur.'], 403);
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
function record_visible(?array $record, string $workspace, bool $admin = false): bool {
    return $record !== null && ($admin || ($record['workspace'] ?? null) === $workspace);
}
if ($action === 'ping' || $action === 'list') {
    $files = glob($dataDir . '/*.json');
    if ($files === false) out(['ok'=>false, 'error'=>'Kayıtlar okunamadı.'], 500);
    $records = [];
    $summary = ($_GET['summary'] ?? '') === '1';
    foreach ($files as $file) {
        $rec = read_record($file, $summary && !$admin);
        if (record_visible($rec, $workspace, $admin)) $records[] = $rec;
    }
    if ($action === 'ping') out(['ok'=>true, 'count'=>count($records), 'workspace'=>$workspace, 'role'=>$role]);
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
    out(['ok'=>true, 'records'=>$records, 'deleteEnabled'=>!$admin, 'workspace'=>$workspace, 'role'=>$role]);
}
if ($action === 'get') {
    $id = $_GET['id'] ?? '';
    if (!valid_id($id)) out(['ok'=>false, 'error'=>'Geçersiz kayıt kimliği.'], 400);
    $rec = read_record($dataDir . '/' . $id . '.json', true);
    if (!record_visible($rec, $workspace, $admin)) out(['ok'=>false, 'error'=>'Kayıt bulunamadı.'], 404);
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
    $existing = read_record($file, true);
    if (!record_visible($existing, $workspace)) out(['ok'=>false, 'error'=>'Kayıt bulunamadı.'], 404);
    if ($existing['revision'] !== $revision || file_exists($target)) {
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
$importId = $body['importId'] ?? null;
if (($id !== null && !valid_id($id)) || !empty($body['createOnly']) || ($importId !== null && ($id !== null || !valid_id($importId)))) {
    out(['ok'=>false, 'error'=>'Geçersiz teklif kimliği.'], 400);
}
if ($revision !== null && ($id === null || !is_string($revision) || !preg_match('/^[a-f0-9]{64}$/D', $revision))) {
    out(['ok'=>false, 'error'=>'Geçersiz teklif sürümü.'], 400);
}
$lock = @fopen($dataDir . '/.write.lock', 'c');
if ($lock === false || !flock($lock, LOCK_EX)) out(['ok'=>false, 'error'=>'Kayıt kilitlenemedi.'], 500);
if ($id !== null) {
    $existing = read_record($dataDir . '/' . $id . '.json', true);
    if (!record_visible($existing, $workspace)) out(['ok'=>false, 'error'=>'Kayıt bulunamadı.'], 404);
    if ($revision !== $existing['revision']) out(['ok'=>false, 'error'=>'Teklifin güncel sürümünü arşivden açın.'], 409);
} elseif ($importId !== null) {
    $id = substr(hash('sha256', "probiyom-import\0" . $workspace . "\0" . $importId), 0, 32);
    if (file_exists($dataDir . '/' . $id . '.json') || file_exists($deletedDir . '/' . $id . '.json')) {
        out(['ok'=>false, 'error'=>'Bu yerel kayıt daha önce aktarılmış.'], 409);
    }
} else {
    do { $id = bin2hex(random_bytes(16)); } while (file_exists($dataDir . '/' . $id . '.json') || file_exists($deletedDir . '/' . $id . '.json'));
}
$path = $dataDir . '/' . $id . '.json';
if (file_exists($deletedDir . '/' . $id . '.json')) out(['ok'=>false, 'error'=>'Silinen teklif yeniden kaydedilemez. Yeni teklif açın.'], 409);
$data = $body['data'];
$data['id'] = $id;
unset($data['workspace'], $data['owner'], $data['createdAt']);
$json = json_encode(['id'=>$id, 'workspace'=>$workspace, 'createdAt'=>$existing['createdAt'] ?? gmdate('Y-m-d\TH:i:s\Z'), 'data'=>$data], JSON_UNESCAPED_UNICODE);
if ($json === false) out(['ok'=>false, 'error'=>'Kayıt kodlanamadı.'], 400);
$tmp = tempnam($dataDir, '.record-');
if ($tmp === false || @file_put_contents($tmp, $json) !== strlen($json) || !@rename($tmp, $path)) {
    if ($tmp !== false) @unlink($tmp);
    out(['ok'=>false, 'error'=>'Kayıt yazılamadı.'], 500);
}
flock($lock, LOCK_UN); fclose($lock);
out(['ok'=>true, 'id'=>$id, 'revision'=>hash('sha256', $json)]);

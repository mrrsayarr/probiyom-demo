<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

function reply(array $data, int $status): never {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (PHP_SAPI !== 'cli-server' && !in_array(strtolower($_SERVER['HTTPS'] ?? ''), ['on', '1'], true)) {
    reply(['ok' => false], 403);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') reply(['ok' => false], 405);
$secret = file_get_contents('php://input', false, null, 0, 65);
if (!is_string($secret) || !preg_match('/^[a-f0-9]{64}$/D', $secret)) reply(['ok' => false], 404);

$private = realpath(dirname(__DIR__, 2) . '/private/probiyom-st');
$webRoot = realpath(dirname(__DIR__));
$helper = $private === false ? false : realpath($private . '/st-pdo.php');
if ($helper === false || $webRoot === false || dirname($helper) !== $private
    || str_starts_with($private . DIRECTORY_SEPARATOR, $webRoot . DIRECTORY_SEPARATOR)) {
    reply(['ok' => false], 503);
}

try {
    require $helper;
    $db = stOpenDatabase($private);
    $query = $db->prepare('SELECT o.data_json FROM offer_share_links l JOIN offers o ON o.id = l.offer_id
        WHERE l.token_hash = UNHEX(?) AND l.revoked_at IS NULL AND o.deleted_at IS NULL
          AND (l.expires_at IS NULL OR l.expires_at > UTC_TIMESTAMP())');
    $query->execute([hash('sha256', $secret)]);
    $json = $query->fetchColumn();
    if ($json === false) reply(['ok' => false], 404);
    $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    $fields = array_flip(['teklifNo', 'teklifTarihi', 'gecerlilikTarihi', 'odemeKosulu', 'ozelOdemeText',
        'musteriFirma', 'musteriYetkili', 'musteriAdres', 'musteriVergi', 'musteriIletisim', 'teklifNot',
        'currency', 'kur', 'kdvDahil', 'kdvOrani', 'indirimYuzde', 'indirimTutar', 'cart', 'grandTotal', 'grandTotalCurrency']);
    $public = array_intersect_key($data, $fields);
    $public['cart'] = array_map(static fn(array $row): array => array_intersect_key($row,
        array_flip(['code', 'name', 'unit', 'cartonQty', 'priceExcl', 'priceIncl', 'qtyType', 'qty', 'discount'])), $public['cart']);
    reply(['ok' => true, 'data' => $public], 200);
} catch (Throwable $error) {
    error_log('Probiyom ST share failed: ' . get_class($error));
    reply(['ok' => false], 503);
}

<?php
declare(strict_types=1);

// This endpoint must be inside a Plesk password-protected directory.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
function stReply(array $payload, int $status = 200): never {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
if (PHP_SAPI !== 'cli-server' && !in_array(strtolower($_SERVER['HTTPS'] ?? ''), ['on', '1'], true)) {
    stReply(['ok' => false, 'error' => 'HTTPS gerekli.'], 403);
}
$private = realpath(dirname(__DIR__, 3) . '/private/probiyom-st');
$root = realpath(dirname(__DIR__, 2));
if ($private === false || $root === false || str_starts_with($private . DIRECTORY_SEPARATOR, $root . DIRECTORY_SEPARATOR)) {
    stReply(['ok' => false, 'error' => 'Sunucu yapılandırması eksik.'], 503);
}
foreach (['st-pdo.php', 'st-staff-auth.php', 'staff.php'] as $file) {
    $path = realpath($private . DIRECTORY_SEPARATOR . $file);
    if ($path === false || dirname($path) !== $private || !is_file($path)) {
        stReply(['ok' => false, 'error' => 'Sunucu yapılandırması eksik.'], 503);
    }
}
require $private . '/st-pdo.php';
require $private . '/st-staff-auth.php';
$staff = require $private . '/staff.php';
$identity = is_array($staff) ? stStaffIdentity($_SERVER, $staff) : null;
if ($identity === null) stReply(['ok' => false, 'error' => 'Çalışan erişimi doğrulanamadı.'], 403);
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if ($method === 'POST') {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $local = PHP_SAPI === 'cli-server' && preg_match('~^http://127\.0\.0\.1:[0-9]+$~D', $origin);
    if ((!$local && !in_array($origin, ['https://www.probiyom.com', 'https://probiyom.com'], true))
        || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') {
        stReply(['ok' => false, 'error' => 'İstek doğrulanamadı.'], 403);
    }
}
$action = $_GET['action'] ?? '';
if (!is_string($action) || !in_array($action, ['ping', 'list', 'get', 'save', 'delete', 'share', 'revoke'], true)) {
    stReply(['ok' => false, 'error' => 'Geçersiz işlem.'], 400);
}
if ($method !== (in_array($action, ['save', 'delete', 'share', 'revoke'], true) ? 'POST' : 'GET')) {
    stReply(['ok' => false, 'error' => 'Geçersiz yöntem.'], 405);
}
$admin = $identity['role'] === 'admin';
try {
    $db = stOpenDatabase($private);
    $workspace = $identity['workspace'];
    $filter = $admin ? '' : ' AND workspace = :workspace';
    if ($action === 'ping' || $action === 'list') {
        $sql = 'SELECT HEX(id) AS id, workspace, data_json, revision, status FROM offers WHERE deleted_at IS NULL' . $filter . ' ORDER BY offer_number DESC';
        $query = $db->prepare($sql);
        $query->execute($admin ? [] : ['workspace' => $workspace]);
        $records = [];
        while ($row = $query->fetch()) {
            $data = json_decode($row['data_json'], true, 512, JSON_THROW_ON_ERROR);
            $cartCount = is_array($data['cart'] ?? null) ? count($data['cart']) : 0;
            $data = array_intersect_key($data, array_flip(['teklifNo', 'musteriFirma', 'musteriEmail', 'teklifTarihi', 'savedAt', 'grandTotal', 'grandTotalCurrency', 'currency']));
            $data['cartCount'] = $cartCount;
            $records[] = ['id' => strtolower($row['id']), 'workspace' => $row['workspace'], 'revision' => (string)$row['revision'], 'status' => $row['status'], 'data' => $data];
        }
        stReply(['ok' => true, 'count' => count($records), 'records' => $records, 'workspace' => $workspace, 'role' => $identity['role'], 'deleteEnabled' => true]);
    }
    $body = [];
    if ($method === 'POST') {
        $raw = file_get_contents('php://input', false, null, 0, 1048577);
        if ($raw === false || strlen($raw) > 1048576) stReply(['ok' => false, 'error' => 'İstek çok büyük.'], 413);
        $body = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($body)) stReply(['ok' => false, 'error' => 'Geçersiz istek.'], 400);
    }
    $id = $method === 'GET' ? ($_GET['id'] ?? null) : ($body['id'] ?? null);
    if ($id !== null && (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/D', $id))) {
        stReply(['ok' => false, 'error' => 'Geçersiz teklif.'], 400);
    }
    if ($action === 'get') {
        if ($id === null) stReply(['ok' => false, 'error' => 'Geçersiz teklif.'], 400);
        $query = $db->prepare('SELECT HEX(id) AS id, workspace, data_json, revision, status FROM offers WHERE id = UNHEX(:id) AND deleted_at IS NULL' . $filter);
        $query->execute($admin ? ['id' => $id] : ['id' => $id, 'workspace' => $workspace]);
        $row = $query->fetch();
        if (!$row) stReply(['ok' => false, 'error' => 'Teklif bulunamadı.'], 404);
        stReply(['ok' => true, 'record' => ['id' => strtolower($row['id']), 'workspace' => $row['workspace'], 'revision' => (string)$row['revision'], 'status' => $row['status'], 'data' => json_decode($row['data_json'], true, 512, JSON_THROW_ON_ERROR)]]);
    }
    if ($action === 'save') {
        $data = $body['data'] ?? null;
        $email = $data['musteriEmail'] ?? null;
        $email = is_string($email) ? strtolower(trim($email)) : '';
        if (!valid_quote($data) || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254 || preg_match('/[^\x21-\x7e]/', $email)) {
            stReply(['ok' => false, 'error' => 'Geçerli müşteri e-postası ve ürün gereklidir.'], 400);
        }
        $status = $body['status'] ?? 'draft';
        if (!in_array($status, ['draft', 'sent', 'accepted', 'rejected'], true)) stReply(['ok' => false, 'error' => 'Geçersiz durum.'], 400);
        $db->beginTransaction();
        $existing = null;
        if ($id !== null) {
            $query = $db->prepare('SELECT data_json, customer_id, revision, workspace FROM offers WHERE id = UNHEX(:id) AND deleted_at IS NULL' . $filter . ' FOR UPDATE');
            $query->execute($admin ? ['id' => $id] : ['id' => $id, 'workspace' => $workspace]);
            $existing = $query->fetch();
            if (!$existing) stReply(['ok' => false, 'error' => 'Teklif bulunamadı.'], 404);
            if (($body['revision'] ?? null) !== (string)$existing['revision']) {
                stReply(['ok' => false, 'error' => 'Teklif değişti. Güncel kaydı açın.'], 409);
            }
            $workspace = $existing['workspace'] ?? $workspace;
        }
        $query = $db->prepare('INSERT INTO customers (workspace, email, created_at) VALUES (:workspace, :email, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)');
        $query->execute(['workspace' => $workspace, 'email' => $email]);
        $customerId = $db->lastInsertId();
        $data['musteriEmail'] = $email;
        $link = null;
        unset($data['workspace'], $data['owner'], $data['createdAt']);
        if ($id === null) {
            $id = bin2hex(random_bytes(16));
            $data['id'] = $id;
            $query = $db->prepare('INSERT INTO offers (id, customer_id, workspace, data_json, status, created_at, updated_at) VALUES (UNHEX(:id), :customer, :workspace, :data, :status, UTC_TIMESTAMP(), UTC_TIMESTAMP())');
            $query->execute(['id' => $id, 'customer' => $customerId, 'workspace' => $workspace, 'data' => json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'status' => $status]);
            $number = $db->lastInsertId();
            $data['teklifNo'] = 'ST-' . $number;
            $query = $db->prepare('UPDATE offers SET data_json = :data WHERE id = UNHEX(:id)');
            $query->execute(['id' => $id, 'data' => json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
            $revision = '1';
            $link = stCreateShare($db, $id, 30);
        } else {
            $revision = (string)$existing['revision'];
            $previous = json_decode($existing['data_json'], true, 512, JSON_THROW_ON_ERROR);
            $data['teklifNo'] = $previous['teklifNo'] ?? '';
            $data['id'] = $id;
            $query = $db->prepare('UPDATE offers SET customer_id = :customer, workspace = :workspace, data_json = :data, status = :status, revision = revision + 1, updated_at = UTC_TIMESTAMP() WHERE id = UNHEX(:id) AND revision = :revision AND deleted_at IS NULL');
            $query->execute(['customer' => $customerId, 'data' => json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'status' => $status, 'id' => $id, 'workspace' => $workspace, 'revision' => $revision]);
            if ($query->rowCount() !== 1) { $db->rollBack(); stReply(['ok' => false, 'error' => 'Teklif bulunamadı veya değişti.'], 409); }
            $revision = (string)((int)$revision + 1);
            if ((string)$existing['customer_id'] !== $customerId) {
                stRevokeShares($db, $id);
                $link = stCreateShare($db, $id, 30);
            }
        }
        $db->commit();
        stReply(['ok' => true, 'id' => $id, 'revision' => $revision, 'teklifNo' => $data['teklifNo'], 'share' => $link]);
    }
    if ($id === null) stReply(['ok' => false, 'error' => 'Geçersiz teklif.'], 400);
    if ($action === 'delete') {
        $revision = $body['revision'] ?? null;
        if (!is_string($revision) || !preg_match('/^[1-9][0-9]{0,19}$/D', $revision)) stReply(['ok' => false, 'error' => 'Geçersiz sürüm.'], 400);
        $query = $db->prepare('UPDATE offers SET deleted_at = UTC_TIMESTAMP(), revision = revision + 1 WHERE id = UNHEX(:id) AND revision = :revision AND deleted_at IS NULL' . $filter);
        $query->execute($admin ? ['id' => $id, 'revision' => $revision] : ['id' => $id, 'workspace' => $workspace, 'revision' => $revision]);
        if ($query->rowCount() !== 1) stReply(['ok' => false, 'error' => 'Teklif bulunamadı veya değişti.'], 409);
        stReply(['ok' => true]);
    }
    $days = $body['days'] ?? 30;
    if (!is_int($days) || $days < 1 || $days > 365) stReply(['ok' => false, 'error' => 'Süre 1–365 gün olmalı.'], 400);
    $db->beginTransaction();
    $query = $db->prepare('SELECT customer_id FROM offers WHERE id = UNHEX(:id) AND deleted_at IS NULL' . $filter . ' FOR UPDATE');
    $query->execute($admin ? ['id' => $id] : ['id' => $id, 'workspace' => $workspace]);
    $offer = $query->fetch();
    if (!$offer) stReply(['ok' => false, 'error' => 'Teklif bulunamadı.'], 404);
    if ($action === 'share' && $offer['customer_id'] === null) stReply(['ok' => false, 'error' => 'Önce müşteri e-postasıyla kaydedin.'], 409);
    stRevokeShares($db, $id);
    $link = $action === 'share' ? stCreateShare($db, $id, $days) : null;
    $db->commit();
    stReply(['ok' => true, 'share' => $link]);
} catch (JsonException $error) {
    stReply(['ok' => false, 'error' => 'JSON okunamadı.'], 400);
} catch (Throwable $error) {
    error_log('Probiyom ST API failed: ' . get_class($error));
    stReply(['ok' => false, 'error' => 'İşlem tamamlanamadı.'], 500);
}

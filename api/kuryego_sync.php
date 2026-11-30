<?php

declare(strict_types=1);

/**
 * Cron / manuel: açık platform siparişlerini KuryeGO ile senkronize et.
 * Örnek: curl "http://localhost:8888/hizligelio/api/kuryego_sync.php?key=..."
 */
require_once __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

$cfgKey = (string) kuryego_config('sync_key', '');
$key = (string) ($_GET['key'] ?? $_SERVER['HTTP_X_SYNC_KEY'] ?? '');
$authed = false;

if ($cfgKey !== '' && hash_equals($cfgKey, $key)) {
    $authed = true;
} elseif (!empty($_SESSION['user']) && (($_SESSION['user']['rol'] ?? '') === 'yonetici')) {
    $authed = true;
}

if (!$authed) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized'], JSON_UNESCAPED_UNICODE);
    exit;
}

$limit = (int) ($_GET['limit'] ?? 40);
$result = kuryego_sync_open_orders($pdo, $limit);
echo json_encode(['ok' => true, 'data' => $result], JSON_UNESCAPED_UNICODE);

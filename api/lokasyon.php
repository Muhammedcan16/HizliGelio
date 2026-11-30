<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/locations.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=3600');

$tip = (string) ($_GET['tip'] ?? '');
$il = trim((string) ($_GET['il'] ?? ''));
$ilce = trim((string) ($_GET['ilce'] ?? ''));

try {
    $payload = match ($tip) {
        'iller' => location_iller(),
        'ilceler' => $il !== '' ? location_ilceler($il) : [],
        'mahalleler' => ($il !== '' && $ilce !== '') ? location_mahalleler($il, $ilce) : [],
        default => throw new InvalidArgumentException('Geçersiz tip'),
    };

    echo json_encode(['ok' => true, 'data' => $payload], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}

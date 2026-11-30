<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('isletme');

vitrin_onizleme_bitir();

header('Content-Type: application/json; charset=utf-8');
echo json_encode(['ok' => true]);

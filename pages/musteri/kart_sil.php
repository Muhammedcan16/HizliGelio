<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('musteri');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/pages/musteri/index.php');
}

verify_csrf();

$user = current_user();
$returnTo = safe_return_to($_POST['return_to'] ?? '/pages/musteri/index.php');
$id = (int) ($_POST['id'] ?? 0);

$stmt = $pdo->prepare('DELETE FROM musteri_kartlar WHERE id = ? AND musteri_id = ?');
$stmt->execute([$id, (int) $user['id']]);

if ($stmt->rowCount() < 1) {
    settings_redirect($returnTo, 'kartlar', 'error', 'Kart bulunamadı.');
}

settings_redirect($returnTo, 'kartlar', 'success', 'Kart silindi.');

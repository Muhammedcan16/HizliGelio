<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('isletme');

$isletmeId = current_isletme_id($pdo);
$user = current_user();
if (!$isletmeId || !$user) {
    flash('error', 'İşletme bilgilerini tamamlamalısın.');
    redirect('/pages/auth/isletme_kayit.php?tamamla=1');
}

$returnTo = (string) ($_POST['return_to'] ?? '/pages/isletme/index.php');
if (!str_starts_with($returnTo, '/pages/isletme/')) {
    $returnTo = '/pages/isletme/index.php';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect($returnTo);
}

verify_csrf();
ensure_isletme_calisma_columns($pdo);

$own = $pdo->prepare('SELECT id FROM isletmeler WHERE id = ? AND kullanici_id = ? LIMIT 1');
$own->execute([$isletmeId, (int) $user['id']]);
if (!$own->fetch()) {
    flash('error', 'İşletme bulunamadı.');
    redirect($returnTo);
}

$parsed = isletme_calisma_saatleri_from_post($_POST);
if (!$parsed['ok'] || $parsed['saatler'] === null) {
    flash('error', (string) ($parsed['hata'] ?? 'Çalışma saatleri kaydedilemedi.'));
    redirect($returnTo);
}

$manuelKapali = isset($_POST['manuel_kapali']) ? 1 : 0;
$json = json_encode($parsed['saatler'], JSON_UNESCAPED_UNICODE);

$pdo->prepare(
    'UPDATE isletmeler
     SET calisma_saatleri = ?, manuel_kapali = ?
     WHERE id = ? AND kullanici_id = ?'
)->execute([$json, $manuelKapali, $isletmeId, (int) $user['id']]);

flash('success', 'Çalışma saatleri kaydedildi.');
redirect($returnTo);

<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('musteri');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/pages/musteri/siparislerim.php');
}

verify_csrf();

$user = current_user();
$siparisId = (int) ($_POST['siparis_id'] ?? 0);
$yildiz = (int) ($_POST['yildiz'] ?? 0);
$yorum = trim((string) ($_POST['yorum'] ?? ''));

if ($siparisId < 1 || $yildiz < 1 || $yildiz > 5) {
    flash('error', 'Geçerli bir yıldız (1-5) seçmelisin.');
    redirect('/pages/musteri/siparislerim.php');
}

$stmt = $pdo->prepare(
    'SELECT * FROM siparisler WHERE id = ? AND musteri_id = ? LIMIT 1'
);
$stmt->execute([$siparisId, $user['id']]);
$siparis = $stmt->fetch();

if (!$siparis) {
    flash('error', 'Sipariş bulunamadı.');
    redirect('/pages/musteri/siparislerim.php');
}

if ($siparis['durum'] !== 'teslim') {
    flash('error', 'Yalnızca teslim edilen siparişler için yorum yazılabilir.');
    redirect('/pages/musteri/siparislerim.php');
}

$exists = $pdo->prepare('SELECT id FROM yorumlar WHERE siparis_id = ? LIMIT 1');
$exists->execute([$siparisId]);
if ($exists->fetch()) {
    flash('info', 'Bu sipariş için zaten yorum yaptın.');
    redirect('/pages/musteri/siparislerim.php');
}

$ins = $pdo->prepare(
    'INSERT INTO yorumlar (siparis_id, musteri_id, isletme_id, yildiz, yorum)
     VALUES (?, ?, ?, ?, ?)'
);
$ins->execute([
    $siparisId,
    $user['id'],
    (int) $siparis['isletme_id'],
    $yildiz,
    $yorum !== '' ? $yorum : null,
]);

flash('success', 'Teşekkürler! Yorumun kaydedildi.');
redirect('/pages/musteri/siparislerim.php');

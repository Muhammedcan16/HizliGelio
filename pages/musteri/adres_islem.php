<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('musteri');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/pages/musteri/index.php');
}

verify_csrf();

$user = current_user();
$musteriId = (int) $user['id'];
$returnTo = safe_return_to($_POST['return_to'] ?? '/pages/musteri/index.php');
$action = (string) ($_POST['action'] ?? '');

if ($action === 'ekle') {
    $takmaAd = trim((string) ($_POST['takma_ad'] ?? ''));
    $il = trim((string) ($_POST['il'] ?? ''));
    $ilce = trim((string) ($_POST['ilce'] ?? ''));
    $mahalle = trim((string) ($_POST['mahalle'] ?? ''));
    $adresDetay = trim((string) ($_POST['adres_detay'] ?? ''));
    $varsayilan = isset($_POST['varsayilan']) ? 1 : 0;

    if ($takmaAd === '' || $adresDetay === '') {
        settings_redirect($returnTo, 'adresler', 'error', 'Takma ad ve adres detayı zorunlu.');
    }
    if (!location_valid($il, $ilce, $mahalle)) {
        settings_redirect($returnTo, 'adresler', 'error', 'Seçilen il / ilçe / mahalle geçersiz.');
    }

    $mevcut = musteri_adresler($pdo, $musteriId);
    if (!$mevcut) {
        $varsayilan = 1;
    }

    if ($varsayilan) {
        $pdo->prepare('UPDATE musteri_adresler SET varsayilan = 0 WHERE musteri_id = ?')->execute([$musteriId]);
    }

    $ins = $pdo->prepare(
        'INSERT INTO musteri_adresler (musteri_id, takma_ad, il, ilce, mahalle, adres_detay, varsayilan)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $ins->execute([$musteriId, $takmaAd, $il, $ilce, $mahalle, $adresDetay, $varsayilan]);
    $yeniId = (int) $pdo->lastInsertId();

    if ($varsayilan) {
        set_musteri_varsayilan_adres($pdo, $musteriId, $yeniId);
    }

    settings_redirect($returnTo, 'adresler', 'success', 'Adres kaydedildi.');
}

if ($action === 'sil') {
    $id = (int) ($_POST['id'] ?? 0);
    $stmt = $pdo->prepare('SELECT * FROM musteri_adresler WHERE id = ? AND musteri_id = ? LIMIT 1');
    $stmt->execute([$id, $musteriId]);
    $adres = $stmt->fetch();

    if (!$adres) {
        settings_redirect($returnTo, 'adresler', 'error', 'Adres bulunamadı.');
    }

    $pdo->prepare('DELETE FROM musteri_adresler WHERE id = ? AND musteri_id = ?')->execute([$id, $musteriId]);

    if ((int) $adres['varsayilan'] === 1) {
        $kalan = musteri_varsayilan_adres($pdo, $musteriId);
        if ($kalan) {
            set_musteri_varsayilan_adres($pdo, $musteriId, (int) $kalan['id']);
        } else {
            sync_musteri_varsayilan_adres($pdo, $musteriId, null);
        }
    }

    settings_redirect($returnTo, 'adresler', 'success', 'Adres silindi.');
}

if ($action === 'varsayilan') {
    $id = (int) ($_POST['id'] ?? 0);
    if (!set_musteri_varsayilan_adres($pdo, $musteriId, $id)) {
        if (!empty($_POST['header_pick'])) {
            flash('error', 'Adres bulunamadı.');
            redirect($returnTo);
        }
        settings_redirect($returnTo, 'adresler', 'error', 'Adres bulunamadı.');
    }
    if (!empty($_POST['header_pick'])) {
        flash('success', 'Teslimat adresi güncellendi.');
        redirect($returnTo);
    }
    settings_redirect($returnTo, 'adresler', 'success', 'Varsayılan adres güncellendi.');
}

settings_redirect($returnTo, 'adresler', 'error', 'Geçersiz işlem.');

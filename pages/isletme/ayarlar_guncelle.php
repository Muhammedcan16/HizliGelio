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

$own = $pdo->prepare('SELECT * FROM isletmeler WHERE id = ? AND kullanici_id = ? LIMIT 1');
$own->execute([$isletmeId, (int) $user['id']]);
$isletme = $own->fetch();
if (!$isletme) {
    flash('error', 'İşletme bulunamadı.');
    redirect($returnTo);
}

ensure_isletme_harita_link_column($pdo);
ensure_isletme_calisma_columns($pdo);

$aciklama = trim((string) ($_POST['aciklama'] ?? ''));
$il = trim((string) ($_POST['il'] ?? ''));
$ilce = trim((string) ($_POST['ilce'] ?? ''));
$mahalle = trim((string) ($_POST['mahalle'] ?? ''));
$adres = trim((string) ($_POST['adres'] ?? ''));
$haritaRaw = trim((string) ($_POST['harita_link'] ?? ''));
$haritaLink = $haritaRaw !== '' ? normalize_harita_link($haritaRaw) : null;
$logoSil = isset($_POST['logo_sil']);
$manuelKapali = isset($_POST['manuel_kapali']) ? 1 : 0;
$calismaParsed = isletme_calisma_saatleri_from_post($_POST);

$mevcutSifre = (string) ($_POST['mevcut_sifre'] ?? '');
$yeniSifre = (string) ($_POST['yeni_sifre'] ?? '');
$yeniSifre2 = (string) ($_POST['yeni_sifre2'] ?? '');
$sifreGuncelle = ($mevcutSifre !== '' || $yeniSifre !== '' || $yeniSifre2 !== '');

if ($il === '' || $ilce === '' || $mahalle === '') {
    flash('error', 'İl, ilçe ve mahalle zorunlu.');
    redirect($returnTo . (str_contains($returnTo, '?') ? '&' : '?') . 'ayarlar=1');
}
if (!location_valid($il, $ilce, $mahalle)) {
    flash('error', 'Seçilen il / ilçe / mahalle geçersiz.');
    redirect($returnTo . (str_contains($returnTo, '?') ? '&' : '?') . 'ayarlar=1');
}
if ($haritaRaw !== '' && $haritaLink === null) {
    flash('error', 'Harita linki geçersiz. Google Maps, Apple Maps veya Yandex Maps bağlantısı gir.');
    redirect($returnTo . (str_contains($returnTo, '?') ? '&' : '?') . 'ayarlar=1');
}
if (!$calismaParsed['ok'] || $calismaParsed['saatler'] === null) {
    flash('error', (string) ($calismaParsed['hata'] ?? 'Çalışma saatleri geçersiz.'));
    redirect($returnTo . (str_contains($returnTo, '?') ? '&' : '?') . 'ayarlar=1');
}
$calismaJson = json_encode($calismaParsed['saatler'], JSON_UNESCAPED_UNICODE);

$logo = $isletme['logo'] ?? null;
if ($logoSil) {
    $logo = null;
}

try {
    if (!empty($_FILES['logo_file']['name'])) {
        $path = save_isletme_logo_upload($_FILES['logo_file'], $isletmeId);
        if ($path) {
            $logo = $path;
        }
    }
} catch (Throwable $e) {
    flash('error', $e->getMessage());
    redirect($returnTo . (str_contains($returnTo, '?') ? '&' : '?') . 'ayarlar=1');
}

if ($sifreGuncelle) {
    $dbUser = $pdo->prepare('SELECT sifre FROM kullanicilar WHERE id = ? LIMIT 1');
    $dbUser->execute([(int) $user['id']]);
    $row = $dbUser->fetch();
    if (!$row || !password_verify($mevcutSifre, (string) $row['sifre'])) {
        flash('error', 'Mevcut şifre hatalı.');
        redirect($returnTo . (str_contains($returnTo, '?') ? '&' : '?') . 'ayarlar=1');
    }
    if (strlen($yeniSifre) < 6) {
        flash('error', 'Yeni şifre en az 6 karakter olmalı.');
        redirect($returnTo . (str_contains($returnTo, '?') ? '&' : '?') . 'ayarlar=1');
    }
    if ($yeniSifre !== $yeniSifre2) {
        flash('error', 'Yeni şifreler eşleşmiyor.');
        redirect($returnTo . (str_contains($returnTo, '?') ? '&' : '?') . 'ayarlar=1');
    }
    $pdo->prepare('UPDATE kullanicilar SET sifre = ? WHERE id = ? AND rol = ?')
        ->execute([password_hash($yeniSifre, PASSWORD_DEFAULT), (int) $user['id'], 'isletme']);
}

$pdo->prepare(
    'UPDATE isletmeler
     SET aciklama = ?, calisma_saatleri = ?, manuel_kapali = ?, logo = ?,
         il = ?, ilce = ?, mahalle = ?, adres = ?, harita_link = ?
     WHERE id = ? AND kullanici_id = ?'
)->execute([
    $aciklama !== '' ? $aciklama : null,
    $calismaJson,
    $manuelKapali,
    $logo,
    $il,
    $ilce,
    $mahalle,
    $adres !== '' ? $adres : null,
    $haritaLink,
    $isletmeId,
    (int) $user['id'],
]);

flash('success', $sifreGuncelle ? 'Ayarlar ve şifre güncellendi.' : 'Ayarlar kaydedildi.');
redirect($returnTo);

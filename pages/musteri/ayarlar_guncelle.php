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
$tab = (string) ($_POST['settings_tab'] ?? 'profil');

$ad = trim((string) ($_POST['ad'] ?? ''));
$email = strtolower(trim((string) ($_POST['email'] ?? '')));
$telefon = normalize_phone((string) ($_POST['telefon'] ?? ''));
$mevcutSifre = (string) ($_POST['mevcut_sifre'] ?? '');
$yeniSifre = (string) ($_POST['yeni_sifre'] ?? '');
$yeniSifre2 = (string) ($_POST['yeni_sifre2'] ?? '');

if ($ad === '') {
    settings_redirect($returnTo, 'profil', 'error', 'Ad soyad zorunludur.');
}
if (!is_valid_email_address($email)) {
    settings_redirect($returnTo, 'profil', 'error', 'Geçerli bir e-posta adresi gir.');
}
if (!is_valid_tr_phone($telefon)) {
    settings_redirect($returnTo, 'profil', 'error', 'Geçerli bir telefon numarası gir (05xxxxxxxxx).');
}

$stmt = $pdo->prepare('SELECT * FROM kullanicilar WHERE id = ? AND rol = ? LIMIT 1');
$stmt->execute([(int) $user['id'], 'musteri']);
$dbUser = $stmt->fetch();

if (!$dbUser) {
    flash('error', 'Kullanıcı bulunamadı.');
    redirect('/pages/auth/giris.php');
}

ensure_kullanici_telefon_unique($pdo);

$eskiEmail = strtolower((string) $dbUser['email']);
$eskiTelefon = normalize_phone((string) ($dbUser['telefon'] ?? ''));
$iletisimDegisti = $email !== $eskiEmail || $telefon !== $eskiTelefon;
$sifreGuncelle = ($yeniSifre !== '' || $yeniSifre2 !== '');

if ($iletisimDegisti && !password_verify($mevcutSifre, (string) $dbUser['sifre'])) {
    settings_redirect($returnTo, 'profil', 'error', 'E-posta veya telefonu değiştirmek için mevcut şifreni yaz.');
}

$mailVar = $pdo->prepare('SELECT id FROM kullanicilar WHERE LOWER(email) = ? AND id <> ? LIMIT 1');
$mailVar->execute([$email, (int) $user['id']]);
if ($mailVar->fetch()) {
    settings_redirect($returnTo, 'profil', 'error', 'Bu e-posta başka bir hesapta kayıtlı.');
}
$telVar = $pdo->prepare('SELECT id FROM kullanicilar WHERE telefon = ? AND id <> ? LIMIT 1');
$telVar->execute([$telefon, (int) $user['id']]);
if ($telVar->fetch()) {
    settings_redirect($returnTo, 'profil', 'error', 'Bu telefon başka bir hesapta kayıtlı.');
}

if ($sifreGuncelle) {
    if ($mevcutSifre === '' || $yeniSifre === '' || $yeniSifre2 === '') {
        settings_redirect($returnTo, 'profil', 'error', 'Şifre değiştirmek için tüm şifre alanlarını doldurun.');
    }
    if (!password_verify($mevcutSifre, $dbUser['sifre'])) {
        settings_redirect($returnTo, 'profil', 'error', 'Mevcut şifre hatalı.');
    }
    if (strlen($yeniSifre) < 6) {
        settings_redirect($returnTo, 'profil', 'error', 'Yeni şifre en az 6 karakter olmalı.');
    }
    if ($yeniSifre !== $yeniSifre2) {
        settings_redirect($returnTo, 'profil', 'error', 'Yeni şifreler eşleşmiyor.');
    }
}

try {
    $emailDogrulandi = $email === $eskiEmail ? (int) ($dbUser['email_dogrulandi'] ?? 0) : 0;
    if ($sifreGuncelle) {
        $upd = $pdo->prepare(
            'UPDATE kullanicilar SET ad = ?, email = ?, telefon = ?, email_dogrulandi = ?, sifre = ? WHERE id = ? AND rol = ?'
        );
        $upd->execute([
            $ad,
            $email,
            $telefon,
            $emailDogrulandi,
            password_hash($yeniSifre, PASSWORD_DEFAULT),
            (int) $user['id'],
            'musteri',
        ]);
    } else {
        $upd = $pdo->prepare(
            'UPDATE kullanicilar SET ad = ?, email = ?, telefon = ?, email_dogrulandi = ? WHERE id = ? AND rol = ?'
        );
        $upd->execute([$ad, $email, $telefon, $emailDogrulandi, (int) $user['id'], 'musteri']);
    }

    $_SESSION['user']['ad'] = $ad;
    $_SESSION['user']['email'] = $email;
    $_SESSION['user']['telefon'] = $telefon;
    settings_redirect($returnTo, 'profil', 'success', 'Profilin güncellendi.');
} catch (Throwable $e) {
    settings_redirect($returnTo, 'profil', 'error', 'Güncelleme sırasında bir hata oluştu.');
}

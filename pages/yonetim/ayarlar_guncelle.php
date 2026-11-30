<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('yonetici');

$user = current_user();
$returnTo = (string) ($_POST['return_to'] ?? '/pages/yonetim/index.php');
if (!str_starts_with($returnTo, '/pages/yonetim/')) {
    $returnTo = '/pages/yonetim/index.php';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$user) {
    redirect($returnTo);
}

verify_csrf();

$ad = trim((string) ($_POST['ad'] ?? ''));
$mevcutSifre = (string) ($_POST['mevcut_sifre'] ?? '');
$yeniSifre = (string) ($_POST['yeni_sifre'] ?? '');
$yeniSifre2 = (string) ($_POST['yeni_sifre2'] ?? '');
$sifreGuncelle = ($mevcutSifre !== '' || $yeniSifre !== '' || $yeniSifre2 !== '');
$geri = $returnTo . (str_contains($returnTo, '?') ? '&' : '?') . 'ayarlar=1';

if ($ad === '') {
    flash('error', 'Ad soyad zorunlu.');
    redirect($geri);
}

if ($sifreGuncelle) {
    $dbUser = $pdo->prepare('SELECT sifre FROM kullanicilar WHERE id = ? AND rol = ? LIMIT 1');
    $dbUser->execute([(int) $user['id'], 'yonetici']);
    $row = $dbUser->fetch();
    if (!$row || !password_verify($mevcutSifre, (string) $row['sifre'])) {
        flash('error', 'Mevcut şifre hatalı.');
        redirect($geri);
    }
    if (strlen($yeniSifre) < 6) {
        flash('error', 'Yeni şifre en az 6 karakter olmalı.');
        redirect($geri);
    }
    if ($yeniSifre !== $yeniSifre2) {
        flash('error', 'Yeni şifreler eşleşmiyor.');
        redirect($geri);
    }
    $pdo->prepare('UPDATE kullanicilar SET ad = ?, sifre = ? WHERE id = ? AND rol = ?')
        ->execute([$ad, password_hash($yeniSifre, PASSWORD_DEFAULT), (int) $user['id'], 'yonetici']);
} else {
    $pdo->prepare('UPDATE kullanicilar SET ad = ? WHERE id = ? AND rol = ?')
        ->execute([$ad, (int) $user['id'], 'yonetici']);
}

$_SESSION['user']['ad'] = $ad;
flash('success', $sifreGuncelle ? 'Ayarlar ve şifre güncellendi.' : 'Ayarlar kaydedildi.');
redirect($returnTo);

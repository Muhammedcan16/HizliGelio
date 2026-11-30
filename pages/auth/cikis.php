<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

$user = current_user();
$rol = (string) ($user['rol'] ?? 'musteri');

logout_user();
flash('success', 'Çıkış yapıldı.');

if ($rol === 'yonetici') {
    redirect('/pages/yonetim/giris.php');
}
redirect('/pages/musteri/index.php');

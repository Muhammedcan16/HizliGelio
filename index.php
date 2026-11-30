<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = current_user();
if ($user) {
    if (($user['rol'] ?? '') === 'yonetici' && yonetim_site_onizlemesi()) {
        redirect('/pages/musteri/index.php');
    }
    redirect(role_home((string) ($user['rol'] ?? 'musteri')));
}

redirect('/pages/musteri/index.php');

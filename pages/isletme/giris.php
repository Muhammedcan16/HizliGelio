<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

// Ayrı işletme girişi kaldırıldı; ortak popup kullanılır
if (is_logged_in()) {
    redirect(role_home((string) (current_user()['rol'] ?? 'musteri')));
}

redirect('/pages/musteri/index.php?auth=login');

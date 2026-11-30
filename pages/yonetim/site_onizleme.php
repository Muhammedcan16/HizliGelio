<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('yonetici');

if (isset($_GET['kapat'])) {
    yonetim_site_onizleme_bitir();
    http_response_code(204);
    exit;
}

yonetim_site_onizleme_baslat();
redirect('/pages/musteri/index.php');

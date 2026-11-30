<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('yonetici');

logout_user();
flash('success', 'Yönetim oturumu kapatıldı.');
redirect('/pages/yonetim/giris.php');

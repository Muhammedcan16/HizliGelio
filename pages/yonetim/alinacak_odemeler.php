<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('yonetici');

$sekme = (string) ($_GET['sekme'] ?? 'alinacak');
if (!in_array($sekme, ['alinacak', 'bekleyen', 'hareketler'], true)) {
    $sekme = 'alinacak';
}

redirect('/pages/yonetim/muhasebe.php?sekme=' . urlencode($sekme));

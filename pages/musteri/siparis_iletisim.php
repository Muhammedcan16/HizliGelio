<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Geçersiz istek.']);
    exit;
}

$token = (string) ($_POST['csrf_token'] ?? '');
if (!hash_equals(csrf_token(), $token)) {
    http_response_code(419);
    echo json_encode(['ok' => false, 'message' => 'Geçersiz istek (CSRF).']);
    exit;
}

$user = current_user();
if (!$user || ($user['rol'] ?? '') !== 'musteri') {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Devam etmek için giriş yapmalısın.']);
    exit;
}

$konular = siparis_iletisim_konulari();
$konu = (string) ($_POST['konu'] ?? '');
if (!isset($konular[$konu])) {
    echo json_encode(['ok' => false, 'message' => 'Listeden bir konu seç.']);
    exit;
}

$siparisId = (int) ($_POST['siparis_id'] ?? 0);
$notlar = trim((string) ($_POST['notlar'] ?? ''));
if (mb_strlen($notlar) > 400) {
    echo json_encode(['ok' => false, 'message' => 'Not en fazla 400 karakter olabilir.']);
    exit;
}

$stmt = $pdo->prepare(
    "SELECT s.id, s.durum, s.kurye_teslim_at, s.updated_at, i.isletme_adi, k.telefon AS isletme_telefon
     FROM siparisler s
     JOIN isletmeler i ON i.id = s.isletme_id
     JOIN kullanicilar k ON k.id = i.kullanici_id
     WHERE s.id = ? AND s.musteri_id = ?
     LIMIT 1"
);
$stmt->execute([$siparisId, (int) $user['id']]);
$siparis = $stmt->fetch();
$iletisimAcik = $siparis && (
    in_array((string) $siparis['durum'], ['beklemede', 'hazirlaniyor', 'yolda'], true)
    || siparis_teslim_iletisim_kalan($siparis) > 0
);
if (!$iletisimAcik) {
    echo json_encode(['ok' => false, 'message' => 'Bu sipariş için restoranla iletişim kapalı.']);
    exit;
}

$secim = $konular[$konu];
$kanal = (string) $secim['kanal'];
$telefon = normalize_phone((string) ($siparis['isletme_telefon'] ?? ''));
$telefonVar = $kanal === 'restoran' && is_valid_tr_phone($telefon);

ensure_siparis_iletisim_table($pdo);
$pdo->prepare(
    'INSERT INTO siparis_iletisim (siparis_id, musteri_id, konu, notlar, kanal) VALUES (?, ?, ?, ?, ?)'
)->execute([
    $siparisId,
    (int) $user['id'],
    $konu,
    $notlar !== '' ? $notlar : null,
    $kanal,
]);

if ($kanal === 'restoran') {
    echo json_encode([
        'ok' => true,
        'kanal' => 'restoran',
        'isletme' => (string) $siparis['isletme_adi'],
        'telefon' => $telefonVar ? $telefon : '',
        'message' => $telefonVar
            ? 'Bu farklı bir durum. Seni restorana bağlıyoruz.'
            : 'Restoranın kayıtlı telefonu yok. Talebini ekibimize ilettik, restoranla biz görüşeceğiz.',
    ]);
    exit;
}

echo json_encode([
    'ok' => true,
    'kanal' => 'offline',
    'message' => 'Talebini aldık. Bu bilinen bir konu, ekibimiz sana çevrimdışı dönüş yapacak.',
]);

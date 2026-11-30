<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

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
    echo json_encode(['ok' => false, 'message' => 'Çarkı çevirmek için giriş yapmalısın.', 'auth' => true]);
    exit;
}

$musteriId = (int) $user['id'];

if (cark_bugun_denendi_mi() || kupon_bugun_cevrildi_mi($pdo, $musteriId)) {
    echo json_encode(['ok' => false, 'message' => 'Bugün zaten çarkı çevirdin. Yarın tekrar deneyebilirsin.']);
    exit;
}

$oduller = kupon_oduller($pdo);
if (!$oduller) {
    echo json_encode(['ok' => false, 'message' => 'Şu an ödül bulunamadı.']);
    exit;
}

$pool = [];
foreach ($oduller as $i => $odul) {
    $w = max(1, (int) $odul['agirlik']);
    for ($n = 0; $n < $w; $n++) {
        $pool[] = $i;
    }
}
$secilenIndex = $pool[random_int(0, count($pool) - 1)];
$odul = $oduller[$secilenIndex];
$tip = (string) $odul['tip'];

if ($tip === 'bos') {
    cark_bugun_isaretle();
    echo json_encode([
        'ok' => true,
        'win' => false,
        'index' => $secilenIndex,
        'etiket' => kupon_etiket_metni($odul),
        'message' => 'Bu sefer olmadı. Yarın tekrar şansını dene!',
    ]);
    exit;
}

try {
    $kod = kupon_kod_uret($pdo);
    $expires = (new DateTimeImmutable('+14 days'))->format('Y-m-d H:i:s');
    $stmt = $pdo->prepare(
        'INSERT INTO musteri_kuponlar
         (musteri_id, odul_id, kod, etiket, tip, deger, min_sepet, isletme_ids, aciklama, expires_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $musteriId,
        (int) $odul['id'],
        $kod,
        (string) $odul['etiket'],
        $tip,
        (float) $odul['deger'],
        (float) $odul['min_sepet'],
        $odul['isletme_ids'],
        $odul['aciklama'],
        $expires,
    ]);
    cark_bugun_isaretle();

    $ids = kupon_isletme_ids($odul['isletme_ids'] ?? null);
    $isletmeler = kupon_isletme_adlari($pdo, $ids);

    echo json_encode([
        'ok' => true,
        'win' => true,
        'index' => $secilenIndex,
        'etiket' => kupon_etiket_metni($odul),
        'kod' => $kod,
        'tip' => $tip,
        'deger' => (float) $odul['deger'],
        'min_sepet' => (float) $odul['min_sepet'],
        'aciklama' => (string) ($odul['aciklama'] ?? ''),
        'isletmeler' => $isletmeler,
        'expires_at' => $expires,
        'detay_url' => url('/pages/musteri/kupon.php?kod=' . urlencode($kod)),
        'message' => 'Tebrikler! İndirim kuponunu kazandın.',
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Kupon oluşturulamadı. Tekrar dene.']);
}

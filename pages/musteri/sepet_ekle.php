<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('musteri');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/pages/musteri/index.php');
}

verify_csrf();

$wantsJson = str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
    || strcasecmp((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''), 'XMLHttpRequest') === 0;

$respond = static function (bool $ok, string $message, string $redirectTo, array $extra = []) use ($wantsJson): void {
    $redirectUrl = url($redirectTo);
    if ($wantsJson) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array_merge([
            'ok' => $ok,
            'message' => $message,
            'cart_count' => cart_count(),
            'redirect' => $ok ? null : $redirectUrl,
        ], $extra), JSON_UNESCAPED_UNICODE);
        exit;
    }
    flash($ok ? 'success' : 'error', $message);
    redirect($redirectTo);
};

$urunId = (int) ($_POST['urun_id'] ?? 0);
$adet = max(1, (int) ($_POST['adet'] ?? 1));
$returnTo = safe_return_to($_POST['return_to'] ?? null, '/pages/musteri/urun.php?id=' . max(1, $urunId));

ensure_isletme_calisma_columns($pdo);

$stmt = $pdo->prepare(
    'SELECT u.*, i.isletme_adi, i.durum AS isletme_durum,
            i.calisma_saatleri, i.manuel_kapali
     FROM urunler u
     JOIN isletmeler i ON i.id = u.isletme_id
     WHERE u.id = ? AND u.aktif = 1
     LIMIT 1'
);
$stmt->execute([$urunId]);
$urun = $stmt->fetch();

if (!$urun) {
    $respond(false, 'Ürün bulunamadı.', $returnTo);
}

$isletmeDurum = [
    'durum' => (string) ($urun['isletme_durum'] ?? 'aktif'),
    'calisma_saatleri' => $urun['calisma_saatleri'] ?? null,
    'manuel_kapali' => $urun['manuel_kapali'] ?? 0,
];
if (!isletme_acik_mi($isletmeDurum)) {
    $respond(false, isletme_kapali_mesaj($isletmeDurum), $returnTo);
}

if ((int) $urun['stok'] < $adet) {
    $respond(false, 'Yeterli stok yok.', $returnTo);
}

$secenekIds = [];
if (!empty($_POST['secenek']) && is_array($_POST['secenek'])) {
    foreach ($_POST['secenek'] as $raw) {
        $secenekIds[] = (int) $raw;
    }
}
foreach ($_POST as $key => $value) {
    if (is_string($key) && str_starts_with($key, 'secenek_grup_') && $value !== '') {
        $secenekIds[] = (int) $value;
    }
}

$resolved = resolve_urun_secenekleri($pdo, $urunId, $secenekIds);
if (!$resolved['ok']) {
    $respond(false, (string) $resolved['hata'], '/pages/musteri/urun.php?id=' . $urunId);
}

ensure_urun_kampanya_fiyat_column($pdo);
urun_fiyatlarini_hazirla($pdo, (int) $urun['isletme_id']);
$ekstra = (float) $resolved['ekstra'];
$listeBirim = round((float) $urun['fiyat'] + $ekstra, 2);
$birimFiyat = round(urun_satis_fiyat($urun) + $ekstra, 2);
$urunIsletmeId = (int) $urun['isletme_id'];
$cart = cart();
$mevcutIsletme = cart_isletme_id();

if ($mevcutIsletme !== null && $cart && $mevcutIsletme !== $urunIsletmeId) {
    $mevcutAd = 'diğer işletme';
    $stmtAd = $pdo->prepare('SELECT isletme_adi FROM isletmeler WHERE id = ? LIMIT 1');
    $stmtAd->execute([$mevcutIsletme]);
    $ad = $stmtAd->fetchColumn();
    if ($ad) {
        $mevcutAd = (string) $ad;
    }

    $_SESSION['cart_switch_to'] = [
        'urun_id' => $urunId,
        'isletme_id' => $urunIsletmeId,
        'isletme_adi' => (string) $urun['isletme_adi'],
        'return_to' => '/pages/musteri/urun.php?id=' . $urunId,
    ];

    $respond(
        false,
        'Aynı anda yalnızca bir işletmeden sipariş verebilirsin. Sepetinde «' . $mevcutAd . '» ürünleri var. Önce bu siparişi tamamla veya sepeti temizleyip «' . $urun['isletme_adi'] . '» için alışverişe başla.',
        '/pages/musteri/sepet.php?cart_lock=1'
    );
}

$idsSorted = array_map(static fn(array $s) => (int) $s['id'], $resolved['secenekler']);
sort($idsSorted);
$key = $urunId . ':' . implode('-', $idsSorted);

if (isset($cart[$key])) {
    $yeniAdet = (int) $cart[$key]['adet'] + $adet;
    if ($yeniAdet > (int) $urun['stok']) {
        $respond(false, 'Sepetteki miktar stoku aşıyor.', '/pages/musteri/urun.php?id=' . $urunId);
    }
    $cart[$key]['adet'] = $yeniAdet;
    $cart[$key]['fiyat'] = $birimFiyat;
    $cart[$key]['liste_fiyat'] = $listeBirim;
    $cart[$key]['ekstra'] = $ekstra;
} else {
    $cart[$key] = [
        'urun_id' => (int) $urun['id'],
        'isletme_id' => $urunIsletmeId,
        'ad' => $urun['ad'],
        'fiyat' => $birimFiyat,
        'liste_fiyat' => $listeBirim,
        'ekstra' => $ekstra,
        'adet' => $adet,
        'secenekler' => $resolved['secenekler'],
        'secenek_ozet' => $resolved['ozet'],
    ];
}

$_SESSION['cart'] = $cart;
$_SESSION['cart_isletme_id'] = $urunIsletmeId;
unset($_SESSION['cart_switch_to']);

$respond(true, $urun['ad'] . ' sepete eklendi.', $returnTo, [
    'product' => (string) $urun['ad'],
]);

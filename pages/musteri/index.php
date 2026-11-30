<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

ensure_kampanya_plan($pdo);

$user = current_user();
// Yönetici siteyi paneldeki önizleme penceresinden gezer; normal girişte panele döner.
if ($user && ($user['rol'] ?? '') === 'yonetici' && !yonetim_site_onizlemesi()) {
    redirect('/pages/yonetim/index.php');
}

$isMusteri = $user && ($user['rol'] ?? '') === 'musteri';

$takipSiparis = null;
$takipKalemler = [];
$takipAdet = 0;
if ($isMusteri) {
    $takipStmt = $pdo->prepare(
        "SELECT s.id, s.durum, s.toplam, s.created_at, i.id AS isletme_id, i.isletme_adi, i.logo
         FROM siparisler s
         INNER JOIN isletmeler i ON i.id = s.isletme_id
         WHERE s.musteri_id = ? AND s.durum <> 'iptal'
         ORDER BY CASE WHEN s.durum IN ('beklemede', 'hazirlaniyor', 'yolda') THEN 0 ELSE 1 END, s.id DESC
         LIMIT 1"
    );
    $takipStmt->execute([(int) $user['id']]);
    $takipSiparis = $takipStmt->fetch() ?: null;
    if ($takipSiparis) {
        $kalemStmt = $pdo->prepare(
            'SELECT urun_adi, adet FROM siparis_kalemleri WHERE siparis_id = ? ORDER BY id ASC LIMIT 3'
        );
        $kalemStmt->execute([(int) $takipSiparis['id']]);
        $takipKalemler = $kalemStmt->fetchAll();
        $adetStmt = $pdo->prepare('SELECT COALESCE(SUM(adet), 0) FROM siparis_kalemleri WHERE siparis_id = ?');
        $adetStmt->execute([(int) $takipSiparis['id']]);
        $takipAdet = (int) $adetStmt->fetchColumn();
    }
}

$kategoriId = isset($_GET['kategori']) ? (int) $_GET['kategori'] : 0;
$q = trim((string) ($_GET['q'] ?? ''));
$siralama = (string) ($_GET['siralama'] ?? 'onerilen');
$hizli = (string) ($_GET['hizli'] ?? '');
$odeme = (string) ($_GET['odeme'] ?? '');
$minSepetFiltre = (string) ($_GET['min_sepet'] ?? '');
$fiyat = (string) ($_GET['fiyat'] ?? '');
$il = trim((string) ($_GET['il'] ?? ''));

$allowedSira = ['onerilen', 'sure', 'mesafe', 'puan'];
if (!in_array($siralama, $allowedSira, true)) {
    $siralama = 'onerilen';
}
$allowedHizli = ['express', 'stok', 'puan4', 'kampanya'];
if ($hizli !== '' && !in_array($hizli, $allowedHizli, true)) {
    $hizli = '';
}
$allowedOdeme = ['online', 'nakit', 'kapida_temassiz', 'kapida_kart', 'ticket'];
if ($odeme !== '' && !in_array($odeme, $allowedOdeme, true)) {
    $odeme = '';
}
$allowedMin = ['0', '100', '150', '200', '300'];
if ($minSepetFiltre !== '' && !in_array($minSepetFiltre, $allowedMin, true)) {
    $minSepetFiltre = '';
}
$allowedFiyat = ['0-100', '100-200', '200-350', '350+'];
if ($fiyat !== '' && !in_array($fiyat, $allowedFiyat, true)) {
    $fiyat = '';
}
$tanimliIller = location_iller();
if ($il !== '' && !in_array($il, $tanimliIller, true)) {
    $il = '';
}

ensure_kategoriler_gorsel_column($pdo);
ensure_isletme_calisma_columns($pdo);
$kategoriler = $pdo->query(
    'SELECT * FROM kategoriler WHERE aktif = 1 ORDER BY sira ASC, ad ASC'
)->fetchAll();

$where = ["i.durum = 'aktif'"];
$params = [];

if ($il !== '') {
    $where[] = 'i.il = ?';
    $params[] = $il;
}

if ($kategoriId > 0) {
    $where[] = 'EXISTS (
        SELECT 1 FROM urunler u
        WHERE u.isletme_id = i.id AND u.aktif = 1 AND u.kategori_id = ?
    )';
    $params[] = $kategoriId;
}

if ($q !== '') {
    $where[] = '(
        i.isletme_adi LIKE ?
        OR i.isletme_turu LIKE ?
        OR i.aciklama LIKE ?
        OR EXISTS (
            SELECT 1 FROM urunler u
            WHERE u.isletme_id = i.id AND u.aktif = 1 AND (u.ad LIKE ? OR u.aciklama LIKE ?)
        )
    )';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}

if ($hizli === 'stok' || $hizli === 'express') {
    $where[] = 'EXISTS (
        SELECT 1 FROM urunler u
        WHERE u.isletme_id = i.id AND u.aktif = 1 AND u.stok > 0
    )';
}

if ($hizli === 'kampanya') {
    $where[] = 'EXISTS (
        SELECT 1 FROM isletme_kampanyalar k
        WHERE k.isletme_id = i.id AND k.aktif = 1
          AND (k.baslangic IS NULL OR k.baslangic <= CURDATE())
          AND (k.bitis IS NULL OR k.bitis >= CURDATE())
    )';
}

if ($fiyat !== '') {
    if ($fiyat === '350+') {
        $where[] = 'EXISTS (
            SELECT 1 FROM urunler u
            WHERE u.isletme_id = i.id AND u.aktif = 1 AND u.fiyat >= 350
        )';
    } else {
        [$fMin, $fMax] = array_map('floatval', explode('-', $fiyat));
        $where[] = 'EXISTS (
            SELECT 1 FROM urunler u
            WHERE u.isletme_id = i.id AND u.aktif = 1 AND u.fiyat >= ? AND u.fiyat <= ?
        )';
        $params[] = $fMin;
        $params[] = $fMax;
    }
}

$havingExtra = [];
if ($hizli === 'puan4') {
    $havingExtra[] = 'avg_yildiz >= 4';
}

$orderSql = match ($siralama) {
    'sure' => 'i.id ASC',
    'mesafe' => 'i.ilce ASC, i.isletme_adi ASC',
    'puan' => 'avg_yildiz DESC, yorum_sayisi DESC, i.isletme_adi ASC',
    default => 'avg_yildiz DESC, yorum_sayisi DESC, i.isletme_adi ASC',
};

$havingSql = 'urun_sayisi > 0';
if ($havingExtra) {
    $havingSql .= ' AND ' . implode(' AND ', $havingExtra);
}

$sql = "SELECT i.*,
               COALESCE(AVG(y.yildiz), 0) AS avg_yildiz,
               COUNT(y.id) AS yorum_sayisi,
               (SELECT COUNT(*) FROM urunler u2 WHERE u2.isletme_id = i.id AND u2.aktif = 1) AS urun_sayisi,
               (SELECT MIN(u3.fiyat) FROM urunler u3 WHERE u3.isletme_id = i.id AND u3.aktif = 1) AS min_urun_fiyat
        FROM isletmeler i
        LEFT JOIN yorumlar y ON y.isletme_id = i.id
        WHERE " . implode(' AND ', $where) . "
        GROUP BY i.id
        HAVING $havingSql
        ORDER BY $orderSql";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$isletmeler = $stmt->fetchAll();

$kategoriSayilari = [];
$katCountRows = $pdo->query(
    'SELECT u.kategori_id, COUNT(DISTINCT u.isletme_id) AS adet
     FROM urunler u
     WHERE u.aktif = 1
     GROUP BY u.kategori_id'
)->fetchAll();
foreach ($katCountRows as $row) {
    $kategoriSayilari[(int) $row['kategori_id']] = (int) $row['adet'];
}

$kampanyaSql = "SELECT k.*, i.isletme_adi
     FROM isletme_kampanyalar k
     JOIN isletmeler i ON i.id = k.isletme_id
     WHERE k.aktif = 1 AND i.durum = 'aktif'
       AND (k.baslangic IS NULL OR k.baslangic <= CURDATE())
       AND (k.bitis IS NULL OR k.bitis >= CURDATE())";
$kampanyaParams = [];
if ($il !== '') {
    $kampanyaSql .= ' AND i.il = ?';
    $kampanyaParams[] = $il;
}
$kampanyaSql .= ' ORDER BY k.sira ASC, k.id ASC';
$kampanyaStmt = $pdo->prepare($kampanyaSql);
$kampanyaStmt->execute($kampanyaParams);
$kampanyalar = $kampanyaStmt->fetchAll();

$kampanyaByIsletme = [];
foreach ($kampanyalar as $kampanya) {
    $kampanyaByIsletme[(int) $kampanya['isletme_id']][] = $kampanya;
}

$aktifFiltreSayisi = 0;
foreach ([$kategoriId > 0, $hizli !== '', $siralama !== 'onerilen', $q !== '', $odeme !== '', $minSepetFiltre !== '', $fiyat !== '', $il !== ''] as $aktifMi) {
    if ($aktifMi) {
        $aktifFiltreSayisi++;
    }
}

$siralamaEtiketleri = [
    'onerilen' => 'Önerilen (Varsayılan)',
    'sure' => 'Teslimat Süresi',
    'mesafe' => 'Mesafe',
    'puan' => 'Restoran Puanı',
];

$hizliEtiketleri = [
    'express' => 'Express teslimat',
    'stok' => 'Stokta var',
    'puan4' => '4+ puan',
    'kampanya' => 'Kampanyalı',
];

$odemeEtiketleri = [
    'online' => 'Online Kredi Kartı/Banka Kartı',
    'nakit' => 'Nakit',
    'kapida_temassiz' => 'Kapıda Temassız Kartla Ödeme',
    'kapida_kart' => 'Kapıda Kredi Kartı',
    'ticket' => 'Ticket Restaurant Online',
];

$minSepetEtiketleri = [
    '0' => '0 TL · Tümü',
    '100' => '100 TL+',
    '150' => '150 TL+',
    '200' => '200 TL+',
    '300' => '300 TL+',
];

$fiyatEtiketleri = [
    '0-100' => '0 – 100 TL',
    '100-200' => '100 – 200 TL',
    '200-350' => '200 – 350 TL',
    '350+' => '350 TL+',
];

$varsayilanMinSepet = (float) app_config('muhasebe.kurye_ucreti', 29.90) > 0 ? 150.0 : 150.0;
$teslimatUcretiGosterim = (float) app_config('muhasebe.kurye_ucreti', 29.90);

$buildUrl = static function (array $overrides = []) use ($kategoriId, $q, $siralama, $hizli, $odeme, $minSepetFiltre, $fiyat, $il): string {
    $kategori = array_key_exists('kategori', $overrides) ? $overrides['kategori'] : ($kategoriId > 0 ? $kategoriId : null);
    $queryQ = array_key_exists('q', $overrides) ? $overrides['q'] : ($q !== '' ? $q : null);
    $querySira = array_key_exists('siralama', $overrides) ? $overrides['siralama'] : ($siralama !== 'onerilen' ? $siralama : null);
    $queryHizli = array_key_exists('hizli', $overrides) ? $overrides['hizli'] : ($hizli !== '' ? $hizli : null);
    $queryOdeme = array_key_exists('odeme', $overrides) ? $overrides['odeme'] : ($odeme !== '' ? $odeme : null);
    $queryMin = array_key_exists('min_sepet', $overrides) ? $overrides['min_sepet'] : ($minSepetFiltre !== '' ? $minSepetFiltre : null);
    $queryFiyat = array_key_exists('fiyat', $overrides) ? $overrides['fiyat'] : ($fiyat !== '' ? $fiyat : null);
    $queryIl = array_key_exists('il', $overrides) ? $overrides['il'] : ($il !== '' ? $il : null);

    $query = array_filter([
        'kategori' => $kategori,
        'q' => $queryQ,
        'siralama' => $querySira,
        'hizli' => $queryHizli,
        'odeme' => $queryOdeme,
        'min_sepet' => $queryMin,
        'fiyat' => $queryFiyat,
        'il' => $queryIl,
    ], static fn($v) => $v !== null && $v !== '');

    $path = '/pages/musteri/index.php';
    return $query ? $path . '?' . http_build_query($query) : $path;
};

$pageTitle = 'İşletmeler';
$bodyClass = 'page-market';
require __DIR__ . '/../../includes/header.php';
?>

<div class="market-layout">
    <button type="button" class="filter-toggle" id="filterToggle" aria-expanded="false" aria-controls="filterPanel">
        <span class="filter-toggle__left">
            <span class="filter-toggle__glyph" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M4 6h16M7 12h10M10 18h4" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
            </span>
            <span class="filter-toggle__label">Filtrele</span>
            <?php if ($aktifFiltreSayisi > 0): ?>
                <span class="filter-toggle__badge"><?= (int) $aktifFiltreSayisi ?></span>
            <?php endif; ?>
        </span>
        <span class="filter-toggle__icon" aria-hidden="true"></span>
    </button>

    <div class="filter-backdrop" id="filterBackdrop" hidden></div>

    <aside class="filter-panel" id="filterPanel" role="dialog" aria-modal="true" aria-labelledby="filterPanelTitle">
        <div class="filter-panel__grab" aria-hidden="true"></div>
        <div class="filter-panel__head">
            <div class="filter-panel__title">
                <div>
                    <h2 id="filterPanelTitle">Filtrele</h2>
                </div>
            </div>
            <div class="filter-panel__actions">
                <?php if ($aktifFiltreSayisi > 0): ?>
                    <a class="filter-reset" href="<?= e(url('/pages/musteri/index.php')) ?>">Temizle</a>
                <?php endif; ?>
                <button type="button" class="filter-panel__close" id="filterClose" aria-label="Filtreleri kapat">
                    <svg width="18" height="18" viewBox="0 0 14 14" fill="none" aria-hidden="true">
                        <path d="M2 2l10 10M12 2L2 12" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                    </svg>
                </button>
            </div>
        </div>

        <?php if ($aktifFiltreSayisi > 0): ?>
            <div class="filter-active">
                <?php if ($q !== ''): ?>
                    <a class="filter-chip" href="<?= e(url($buildUrl(['q' => null]))) ?>">Arama: <?= e($q) ?> <span aria-hidden="true">×</span></a>
                <?php endif; ?>
                <?php if ($siralama !== 'onerilen'): ?>
                    <a class="filter-chip" href="<?= e(url($buildUrl(['siralama' => null]))) ?>"><?= e($siralamaEtiketleri[$siralama] ?? 'Sıralama') ?> <span aria-hidden="true">×</span></a>
                <?php endif; ?>
                <?php if ($hizli !== '' && isset($hizliEtiketleri[$hizli])): ?>
                    <a class="filter-chip" href="<?= e(url($buildUrl(['hizli' => null]))) ?>"><?= e($hizliEtiketleri[$hizli]) ?> <span aria-hidden="true">×</span></a>
                <?php endif; ?>
                <?php if ($kategoriId > 0): ?>
                    <?php
                    $aktifKatAd = 'Mutfak';
                    foreach ($kategoriler as $kat) {
                        if ((int) $kat['id'] === $kategoriId) {
                            $aktifKatAd = (string) $kat['ad'];
                            break;
                        }
                    }
                    ?>
                    <a class="filter-chip" href="<?= e(url($buildUrl(['kategori' => null]))) ?>"><?= e($aktifKatAd) ?> <span aria-hidden="true">×</span></a>
                <?php endif; ?>
                <?php if ($odeme !== '' && isset($odemeEtiketleri[$odeme])): ?>
                    <a class="filter-chip" href="<?= e(url($buildUrl(['odeme' => null]))) ?>"><?= e($odemeEtiketleri[$odeme]) ?> <span aria-hidden="true">×</span></a>
                <?php endif; ?>
                <?php if ($minSepetFiltre !== ''): ?>
                    <a class="filter-chip" href="<?= e(url($buildUrl(['min_sepet' => null]))) ?>">Min. sepet <?= e($minSepetEtiketleri[$minSepetFiltre] ?? $minSepetFiltre) ?> <span aria-hidden="true">×</span></a>
                <?php endif; ?>
                <?php if ($fiyat !== '' && isset($fiyatEtiketleri[$fiyat])): ?>
                    <a class="filter-chip" href="<?= e(url($buildUrl(['fiyat' => null]))) ?>"><?= e($fiyatEtiketleri[$fiyat]) ?> <span aria-hidden="true">×</span></a>
                <?php endif; ?>
                <?php if ($il !== ''): ?>
                    <a class="filter-chip" href="<?= e(url($buildUrl(['il' => null]))) ?>">Şehir: <?= e($il) ?> <span aria-hidden="true">×</span></a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="filter-block">
            <div class="filter-block__head"><h3>Sıralama</h3></div>
            <div class="filter-radios">
                <?php foreach ($siralamaEtiketleri as $key => $label): ?>
                    <?php $checked = $siralama === $key; ?>
                    <a class="radio-row<?= $checked ? ' is-active' : '' ?>"
                       href="<?= e(url($buildUrl(['siralama' => $key === 'onerilen' ? null : $key]))) ?>">
                        <span class="radio-ui" aria-hidden="true"></span>
                        <span class="radio-label"><?= e($label) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="filter-block">
            <div class="filter-block__head"><h3>Hızlı filtreler</h3></div>
            <div class="filter-pills">
                <a class="filter-pill<?= $hizli === 'express' ? ' active' : '' ?>"
                   href="<?= e(url($buildUrl(['hizli' => $hizli === 'express' ? null : 'express']))) ?>">
                    <span class="filter-pill__ico" aria-hidden="true">⏱</span>
                    Express teslimat
                </a>
                <a class="filter-pill<?= $hizli === 'kampanya' ? ' active' : '' ?>"
                   href="<?= e(url($buildUrl(['hizli' => $hizli === 'kampanya' ? null : 'kampanya']))) ?>">
                    <span class="filter-pill__ico" aria-hidden="true">%</span>
                    Kampanyalı
                </a>
                <a class="filter-pill<?= $hizli === 'puan4' ? ' active' : '' ?>"
                   href="<?= e(url($buildUrl(['hizli' => $hizli === 'puan4' ? null : 'puan4']))) ?>">
                    <span class="filter-pill__ico" aria-hidden="true">★</span>
                    4+ puan
                </a>
            </div>
        </div>

        <div class="filter-block filter-block--cats">
            <div class="filter-block__head">
                <h3>Mutfak</h3>
            </div>
            <div class="filter-search">
                <span class="filter-search__ico" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><circle cx="11" cy="11" r="6.5" stroke="currentColor" stroke-width="1.8"/><path d="m16 16 4 4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </span>
                <input type="search" id="filterCatSearch" placeholder="Mutfak arayın" autocomplete="off">
            </div>
            <div class="filter-checks" id="filterCatList">
                <a class="check-row<?= $kategoriId === 0 ? ' is-active' : '' ?>" href="<?= e(url($buildUrl(['kategori' => null]))) ?>" data-cat-name="tumu">
                    <span class="check-ui" aria-hidden="true"></span>
                    <span class="check-label">Tümü</span>
                    <span class="check-count"><?= array_sum($kategoriSayilari) ?></span>
                </a>
                <?php foreach ($kategoriler as $kat): ?>
                    <?php $katAdet = $kategoriSayilari[(int) $kat['id']] ?? 0; ?>
                    <a
                        class="check-row<?= $kategoriId === (int) $kat['id'] ? ' is-active' : '' ?>"
                        href="<?= e(url($buildUrl(['kategori' => (int) $kat['id']]))) ?>"
                        data-cat-name="<?= e(mb_strtolower((string) $kat['ad'], 'UTF-8')) ?>"
                    >
                        <span class="check-ui" aria-hidden="true"></span>
                        <span class="check-label"><?= e($kat['ad']) ?></span>
                        <span class="check-count"><?= (int) $katAdet ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="filter-block">
            <div class="filter-block__head"><h3>Ödeme seçenekleri</h3></div>
            <div class="filter-checks filter-checks--short">
                <a class="check-row<?= $odeme === '' ? ' is-active' : '' ?>" href="<?= e(url($buildUrl(['odeme' => null]))) ?>">
                    <span class="check-ui" aria-hidden="true"></span>
                    <span class="check-label">Tümü</span>
                </a>
                <?php foreach ($odemeEtiketleri as $key => $label): ?>
                    <a class="check-row<?= $odeme === $key ? ' is-active' : '' ?>"
                       href="<?= e(url($buildUrl(['odeme' => $odeme === $key ? null : $key]))) ?>">
                        <span class="check-ui" aria-hidden="true"></span>
                        <span class="check-label"><?= e($label) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="filter-block">
            <div class="filter-block__head"><h3>Minimum sepet tutarı</h3></div>
            <div class="filter-radios">
                <?php foreach ($minSepetEtiketleri as $key => $label): ?>
                    <?php
                    $isAll = $key === '0';
                    $checked = $isAll ? ($minSepetFiltre === '' || $minSepetFiltre === '0') : ($minSepetFiltre === $key);
                    ?>
                    <a class="radio-row<?= $checked ? ' is-active' : '' ?>"
                       href="<?= e(url($buildUrl(['min_sepet' => $isAll ? null : $key]))) ?>">
                        <span class="radio-ui" aria-hidden="true"></span>
                        <span class="radio-label"><?= e($label) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="filter-block">
            <div class="filter-block__head"><h3>Fiyat aralığı</h3></div>
            <div class="filter-checks filter-checks--short">
                <a class="check-row<?= $fiyat === '' ? ' is-active' : '' ?>" href="<?= e(url($buildUrl(['fiyat' => null]))) ?>">
                    <span class="check-ui" aria-hidden="true"></span>
                    <span class="check-label">Tümü</span>
                </a>
                <?php foreach ($fiyatEtiketleri as $key => $label): ?>
                    <a class="check-row<?= $fiyat === $key ? ' is-active' : '' ?>"
                       href="<?= e(url($buildUrl(['fiyat' => $fiyat === $key ? null : $key]))) ?>">
                        <span class="check-ui" aria-hidden="true"></span>
                        <span class="check-label"><?= e($label) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </aside>

    <section class="market-main">
        <?php if (!$isMusteri): ?>
            <div class="promo-banner">
                <div>
                    <h2>İlk siparişinizde ücretsiz teslimat için kaydolun</h2>
                    <p>İşletmeleri incele, sipariş için üye olman yeterli.</p>
                </div>
                <div class="promo-banner__actions">
                    <button type="button" class="btn btn-promo" data-auth-open="register">Üye ol</button>
                    <button type="button" class="btn btn-outline-light" data-auth-open="login">Giriş Yap</button>
                </div>
            </div>
        <?php endif; ?>

        <div class="promo-strip">
            <button type="button" class="coupon-wheel-cta" id="couponWheelOpen" data-wheel-open>
                <span class="coupon-wheel-cta__visual" aria-hidden="true">
                    <span class="coupon-wheel-cta__mini"></span>
                </span>
                <strong class="coupon-wheel-cta__title">İndirim çarkını çevir</strong>
                <span class="coupon-wheel-cta__action">Çevir</span>
            </button>

            <?php if ($kampanyalar): ?>
                <div class="campaign-rail" id="campaignRail" aria-label="İşletme kampanyaları">
                    <div class="campaign-rail__viewport">
                        <div class="campaign-rail__track" id="campaignTrack">
                            <?php foreach ($kampanyalar as $kampanya): ?>
                                <a
                                    class="campaign-card"
                                    href="<?= e(url('/pages/musteri/isletme.php?id=' . (int) $kampanya['isletme_id'] . '&kampanya=' . (int) $kampanya['id'])) ?>"
                                    style="--campaign-accent: <?= e((string) $kampanya['renk']) ?>"
                                >
                                    <span class="campaign-card__badge"><?= e((string) $kampanya['badge']) ?></span>
                                    <span class="campaign-card__body">
                                        <?php $vitrinBaslik = trim((string) ($kampanya['baslik'] ?? '')); ?>
                                        <strong><?= e($vitrinBaslik !== '' ? $vitrinBaslik : (string) $kampanya['isletme_adi']) ?></strong>
                                        <?php if (trim((string) ($kampanya['aciklama'] ?? '')) !== ''): ?>
                                            <small><?= e((string) $kampanya['aciklama']) ?></small>
                                        <?php endif; ?>
                                    </span>
                                    <span class="campaign-card__go" aria-hidden="true">→</span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="campaign-rail__dots" id="campaignDots" hidden></div>
                </div>
            <?php endif; ?>
        </div>

        <div class="market-section-head">
            <h2>Kategoriler</h2>
            <div class="cat-scroll-nav">
                <button type="button" class="cat-nav-btn" data-cat-scroll="-1" aria-label="Sola kaydır">‹</button>
                <button type="button" class="cat-nav-btn" data-cat-scroll="1" aria-label="Sağa kaydır">›</button>
            </div>
        </div>

        <div class="cat-scroll" id="catScroll">
            <a class="cat-tile<?= $kategoriId === 0 ? ' active' : '' ?>" href="<?= e(url($buildUrl(['kategori' => null]))) ?>">
                <span class="cat-tile__img cat-tile__img--all">Tümü</span>
                <span class="cat-tile__label">Tümü</span>
            </a>
            <?php foreach ($kategoriler as $kat): ?>
                <a
                    class="cat-tile<?= $kategoriId === (int) $kat['id'] ? ' active' : '' ?>"
                    href="<?= e(url($buildUrl(['kategori' => (int) $kat['id']]))) ?>"
                >
                    <img
                        class="cat-tile__img"
                        src="<?= e(kategori_gorsel((string) $kat['ad'], (int) $kat['id'], $kat['gorsel'] ?? null)) ?>"
                        alt="<?= e($kat['ad']) ?>"
                        loading="lazy"
                    >
                    <span class="cat-tile__label"><?= e($kat['ad']) ?></span>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if ($takipSiparis): ?>
            <?php
            $takipDurum = (string) $takipSiparis['durum'];
            $takipAsama = match ($takipDurum) {
                'yolda' => 'yolda',
                'teslim' => 'teslim',
                default => 'hazirlaniyor',
            };
            $takipAdim = $takipAsama === 'teslim' ? 2 : ($takipAsama === 'yolda' ? 1 : 0);
            $takipMetin = match ($takipAsama) {
                'yolda' => 'Kurye siparişinle yola çıktı.',
                'teslim' => 'Siparişin teslim edildi.',
                default => 'Mutfak siparişini hazırlıyor.',
            };
            $takipUrun = [];
            foreach ($takipKalemler as $kalem) {
                $takipUrun[] = (int) $kalem['adet'] . '× ' . (string) $kalem['urun_adi'];
            }
            ?>
            <section class="order-live order-live--<?= e($takipAsama) ?>" aria-label="Sipariş durumu">
                <a class="order-live__card" href="<?= e(url('/pages/musteri/siparislerim.php')) ?>">
                    <div class="order-live__scene" aria-hidden="true">
                        <?php if ($takipAsama === 'yolda'): ?>
                            <div class="scene-road">
                                <span class="scene-road__shop"></span>
                                <span class="scene-road__home"></span>
                                <span class="scene-road__line"></span>
                                <span class="scene-road__bike">
                                    <svg viewBox="0 0 64 40" width="62" height="38" fill="none">
                                        <circle class="scene-road__wheel" cx="16" cy="30" r="7" stroke="#fff" stroke-width="2.4"/>
                                        <circle class="scene-road__wheel" cx="48" cy="30" r="7" stroke="#fff" stroke-width="2.4"/>
                                        <path d="M16 30h10l8-12h10l6 12" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>
                                        <path d="M34 18h8" stroke="#ffb27a" stroke-width="2.4" stroke-linecap="round"/>
                                        <rect x="22" y="8" width="14" height="10" rx="2" fill="#ff6a00" stroke="#fff" stroke-width="1.6"/>
                                    </svg>
                                </span>
                            </div>
                        <?php elseif ($takipAsama === 'teslim'): ?>
                            <div class="scene-done">
                                <span class="scene-done__ring">
                                    <svg viewBox="0 0 32 32" width="32" height="32" fill="none">
                                        <path class="scene-done__check" d="M8 16.5 13.5 22 24 11" stroke="#16803c" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                                    </svg>
                                </span>
                            </div>
                        <?php else: ?>
                            <div class="scene-cook">
                                <span class="scene-cook__steam"></span>
                                <span class="scene-cook__steam"></span>
                                <span class="scene-cook__steam"></span>
                                <span class="scene-cook__pot"></span>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="order-live__body">
                        <p class="order-live__kicker">Siparişin</p>
                        <strong>#<?= (int) $takipSiparis['id'] ?> · <?= e((string) $takipSiparis['isletme_adi']) ?></strong>
                        <p class="order-live__meta">
                            <?= $takipAdet > 0 ? $takipAdet . ' ürün · ' : '' ?><?= e(money((float) $takipSiparis['toplam'])) ?>
                            <?php if ($takipUrun): ?>
                                <span><?= e(implode(' · ', $takipUrun)) ?></span>
                            <?php endif; ?>
                        </p>
                        <ol class="order-live__steps">
                            <li class="<?= $takipAdim > 0 ? 'is-done' : 'is-current' ?>">Hazırlanıyor</li>
                            <li class="<?= $takipAdim > 1 ? 'is-done' : ($takipAdim === 1 ? 'is-current' : '') ?>">Yolda</li>
                            <li class="<?= $takipAdim === 2 ? 'is-current' : '' ?>">Teslim edildi</li>
                        </ol>
                        <p class="order-live__status"><?= e($takipMetin) ?></p>
                    </div>
                </a>
            </section>
        <?php endif; ?>

        <div class="market-section-head" style="margin-top:1.75rem">
            <div>
                <h2>Tüm işletmeler</h2>
                <p class="muted" style="margin:0.2rem 0 0">
                    <?= count($isletmeler) ?> sonuç
                    <?php if ($il !== ''): ?> · <?= e($il) ?><?php endif; ?>
                    <?php if ($q !== ''): ?> · “<?= e($q) ?>”<?php endif; ?>
                </p>
            </div>
        </div>

        <?php if (!$isletmeler): ?>
            <div class="panel"><p class="muted">Bu filtrelere uygun işletme bulunamadı.</p></div>
        <?php else: ?>
            <div class="business-grid">
                <?php foreach ($isletmeler as $isletme): ?>
                    <?php
                    $iid = (int) $isletme['id'];
                    $bizKampanyalar = $kampanyaByIsletme[$iid] ?? [];
                    $sureDk = 20 + (($iid * 7) % 25);
                    $sureText = $sureDk . '-' . ($sureDk + 15) . ' dk';
                    $minSepetText = 'Min. sepet tutarı ' . number_format($varsayilanMinSepet, 0, ',', '.') . ' TL';
                    $kartAcik = isletme_acik_mi($isletme);
                    $acilmaKalan = $kartAcik ? null : isletme_acilmasina_kalan_metin($isletme);
                    ?>
                    <a class="business-card<?= $kartAcik ? '' : ' is-closed' ?>" href="<?= e(url('/pages/musteri/isletme.php?id=' . $iid)) ?>">
                        <div class="business-card__media">
                            <img
                                src="<?= e(isletme_logo_url($iid, $isletme['logo'] ?? null)) ?>"
                                alt="<?= e($isletme['isletme_adi']) ?>"
                                loading="lazy"
                            >
                            <span class="business-card__status <?= $kartAcik ? 'is-open' : 'is-closed' ?>">
                                <span class="business-card__status-label"><?= $kartAcik ? 'Açık' : 'Kapalı' ?></span>
                                <?php if (!$kartAcik && $acilmaKalan !== null): ?>
                                    <span class="business-card__status-eta"><?= e($acilmaKalan) ?></span>
                                <?php endif; ?>
                            </span>
                            <?php if ($bizKampanyalar): ?>
                                <span class="business-card__featured">Öne çıkan</span>
                            <?php endif; ?>
                        </div>
                        <div class="business-card__body">
                            <div class="business-card__title-row">
                                <h3><?= e($isletme['isletme_adi']) ?></h3>
                                <?= stars_html((float) $isletme['avg_yildiz'], (int) $isletme['yorum_sayisi'], 'compact') ?>
                            </div>
                            <p class="business-card__meta-line">
                                <span><?= e($sureText) ?></span>
                                <span class="dot" aria-hidden="true">·</span>
                                <span><?= e($minSepetText) ?></span>
                                <span class="dot" aria-hidden="true">·</span>
                                <span><?= e((string) $isletme['isletme_turu']) ?></span>
                            </p>
                            <p class="business-card__delivery">
                                <span class="business-card__fee-old"><?= e(number_format($teslimatUcretiGosterim, 2, ',', '.')) ?> TL</span>
                                <span class="business-card__fee-promo">İlk siparişte ücretsiz teslimat</span>
                            </p>
                            <?php if ($bizKampanyalar): ?>
                                <div class="business-card__tags">
                                    <?php foreach (array_slice($bizKampanyalar, 0, 3) as $tag): ?>
                                        <span class="biz-offer-tag"><?= e((string) ($tag['badge'] !== '' ? $tag['badge'] : $tag['baslik'])) ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>

<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('isletme');

$isletmeId = current_isletme_id($pdo);
if (!$isletmeId) {
    flash('error', 'İşletme bilgilerini tamamlamalısın.');
    redirect('/pages/auth/isletme_kayit.php?tamamla=1');
}

$ayBas = date('Y-m-01');
$ayBit = date('Y-m-t');
$aylar = [
    1 => 'Ocak', 2 => 'Şubat', 3 => 'Mart', 4 => 'Nisan', 5 => 'Mayıs', 6 => 'Haziran',
    7 => 'Temmuz', 8 => 'Ağustos', 9 => 'Eylül', 10 => 'Ekim', 11 => 'Kasım', 12 => 'Aralık',
];
$ayEtiket = ($aylar[(int) date('n')] ?? '') . ' ' . date('Y');

$oranStmt = $pdo->prepare(
    'SELECT komisyon_orani, odeme_kesinti_orani, kurye_ucreti FROM isletmeler WHERE id = ? LIMIT 1'
);
$oranStmt->execute([$isletmeId]);
$oran = $oranStmt->fetch() ?: [];
$komisyonOran = (float) ($oran['komisyon_orani'] ?? app_config('muhasebe.komisyon_orani', 0.10));
$odemeOran = (float) ($oran['odeme_kesinti_orani'] ?? app_config('muhasebe.odeme_kesinti_orani', 0.025));
$kuryeUcret = (float) ($oran['kurye_ucreti'] ?? app_config('muhasebe.kurye_ucreti', 29.90));

$siparisStmt = $pdo->prepare(
    "SELECT id, toplam, teslimat_modu, kurye_cagrildi_at, odeme_yontemi FROM siparisler
     WHERE isletme_id = ? AND durum = 'teslim'
       AND DATE(COALESCE(updated_at, created_at)) BETWEEN ? AND ?"
);
$siparisStmt->execute([$isletmeId, $ayBas, $ayBit]);
$aySiparisler = $siparisStmt->fetchAll();

$ayGelir = 0.0;
$ayKurye = 0.0;
$ayOdeme = 0.0;
$ayKomisyon = 0.0;
foreach ($aySiparisler as $s) {
    $toplam = (float) $s['toplam'];
    $ayGelir += $toplam;
    $modu = (string) ($s['teslimat_modu'] ?? '');
    $platformKurye = $modu === 'platform' || ($modu !== 'kendi' && !empty($s['kurye_cagrildi_at']));
    if ($platformKurye) {
        $ayKurye += $kuryeUcret;
    }
    $odemeY = (string) ($s['odeme_yontemi'] ?? '');
    if (in_array($odemeY, ['kart', 'kredi_karti'], true)) {
        $ayOdeme += round($toplam * $odemeOran, 2);
    }
    $ayKomisyon += round($toplam * $komisyonOran, 2);
}
$ayGider = $ayKurye + $ayOdeme + $ayKomisyon;
$ayNet = $ayGelir - $ayGider;

$statsStmt = $pdo->prepare(
    "SELECT
        (SELECT COUNT(*) FROM urunler WHERE isletme_id = ?) AS urun,
        (SELECT COUNT(*) FROM siparisler WHERE isletme_id = ? AND durum IN ('hazirlaniyor', 'beklemede')) AS hazirlaniyor,
        (SELECT COALESCE(AVG(yildiz), 0) FROM yorumlar WHERE isletme_id = ?) AS avg_yildiz,
        (SELECT COUNT(*) FROM yorumlar WHERE isletme_id = ?) AS yorum_sayisi"
);
$statsStmt->execute([$isletmeId, $isletmeId, $isletmeId, $isletmeId]);
$stats = $statsStmt->fetch() ?: [
    'urun' => 0,
    'hazirlaniyor' => 0,
    'avg_yildiz' => 0,
    'yorum_sayisi' => 0,
];

ensure_isletme_calisma_columns($pdo);
$calismaStmt = $pdo->prepare(
    'SELECT calisma_saatleri, manuel_kapali, durum FROM isletmeler WHERE id = ? LIMIT 1'
);
$calismaStmt->execute([$isletmeId]);
$calismaRow = $calismaStmt->fetch() ?: [];
$calismaSaatleri = isletme_calisma_saatleri_parse($calismaRow['calisma_saatleri'] ?? null)
    ?? isletme_calisma_saatleri_varsayilan();
$manuelKapali = (int) ($calismaRow['manuel_kapali'] ?? 0) === 1;
$isletmeSimdiAcik = isletme_acik_mi(array_merge($calismaRow, ['durum' => $calismaRow['durum'] ?? 'aktif']));
$calismaOzet = isletme_calisma_ozet(array_merge($calismaRow, [
    'calisma_saatleri' => $calismaRow['calisma_saatleri'] ?? json_encode($calismaSaatleri),
]));

// 4 reklam alanı — aynı alanda birden fazla aktif reklam varsa rotasyon
$panelReklamlar = [1 => null, 2 => null, 3 => null, 4 => null];
try {
    $rekStmt = $pdo->query(
        'SELECT * FROM isletme_panel_reklamlar WHERE aktif = 1 ORDER BY alan ASC, sira ASC, id ASC'
    );
    $aktifReklamlar = $rekStmt ? $rekStmt->fetchAll() : [];
    $grup = [1 => [], 2 => [], 3 => [], 4 => []];
    foreach ($aktifReklamlar as $r) {
        $a = (int) $r['alan'];
        if (isset($grup[$a])) {
            $grup[$a][] = $r;
        }
    }
    $tick = (int) floor(time() / 60); // dakikada bir döner
    foreach ($grup as $alan => $list) {
        if (!$list) {
            continue;
        }
        $panelReklamlar[$alan] = $list[$tick % count($list)];
    }
} catch (Throwable $e) {
    // tablo yoksa reklam alanları boş kalır
}

$pageTitle = 'Anasayfa';
$isletmeNav = 'ozet';
require __DIR__ . '/../../includes/isletme_header.php';
$userAd = (string) (current_user()['ad'] ?? '');
$saat = (int) date('G');
$selam = $saat < 12 ? 'Günaydın' : ($saat < 18 ? 'İyi günler' : 'İyi akşamlar');
?>

<section class="crm-hero">
    <div class="crm-hero__text">
        <p class="crm-hero__eyebrow"><?= e($ayEtiket) ?></p>
        <h2><?= e($selam) ?><?= $userAd !== '' ? ', ' . e(explode(' ', $userAd)[0]) : '' ?></h2>
        <p class="crm-lead" style="margin:0">Bu ayın kazanç özeti ve panel durumu.</p>
    </div>
    <a class="crm-hero__cta" href="<?= e(url('/pages/isletme/siparisler.php?durum=hazirlaniyor')) ?>">
        <strong><?= (int) $stats['hazirlaniyor'] ?></strong>
        <span>hazırlanan sipariş</span>
    </a>
</section>

<div class="crm-money-stats">
    <div class="crm-money-stat crm-money-stat--in">
        <small>Aylık gelir</small>
        <strong><?= e(money($ayGelir)) ?></strong>
        <span><?= count($aySiparisler) ?> teslim sipariş</span>
    </div>
    <div class="crm-money-stat crm-money-stat--out">
        <small>Aylık gider</small>
        <strong><?= e(money($ayGider)) ?></strong>
        <span>
            Kurye <?= e(money($ayKurye)) ?>
            · Ödeme <?= e(money($ayOdeme)) ?>
            · Komisyon <?= e(money($ayKomisyon)) ?>
        </span>
    </div>
    <div class="crm-money-stat crm-money-stat--net<?= $ayNet < 0 ? ' is-neg' : '' ?>">
        <small>Aylık net</small>
        <strong><?= e(money($ayNet)) ?></strong>
        <span><a href="<?= e(url('/pages/isletme/muhasebe.php')) ?>">Muhasebe detayı →</a></span>
    </div>
</div>

<div class="stats crm-stats">
    <div class="stat">
        <span class="stat__label">Hazırlanıyor</span>
        <strong><?= (int) $stats['hazirlaniyor'] ?></strong>
        <span>sipariş</span>
    </div>
    <div class="stat">
        <span class="stat__label">Menü</span>
        <strong><?= (int) $stats['urun'] ?></strong>
        <span>ürün</span>
    </div>
    <div class="stat">
        <span class="stat__label">Puan</span>
        <strong><?= e(number_format((float) $stats['avg_yildiz'], 1, ',', '.')) ?></strong>
        <span><?= (int) $stats['yorum_sayisi'] ?> değerlendirme</span>
    </div>
    <a class="stat stat--link" href="<?= e(url('/pages/isletme/yorumlar.php')) ?>">
        <span class="stat__label">Yorumlar</span>
        <strong><?= (int) $stats['yorum_sayisi'] ?></strong>
        <span>gelen yorum →</span>
    </a>
</div>

<section
    class="crm-panel crm-calisma-panel"
    id="calisma-saatleri"
    data-calisma-accordion
>
    <button
        type="button"
        class="crm-calisma-toggle"
        data-calisma-toggle
        aria-expanded="false"
        aria-controls="calismaSaatleriBody"
    >
        <span class="crm-calisma-toggle__main">
            <strong>Çalışma gün ve saatleri</strong>
            <small>Müşteriler yalnızca açık olduğun saatlerde sipariş verebilir.</small>
            <span class="crm-calisma-toggle__ozet muted"><?= e($calismaOzet) ?></span>
        </span>
        <span class="crm-calisma-toggle__aside">
            <span class="badge <?= $isletmeSimdiAcik ? 'badge-aktif' : 'badge-iptal' ?>">
                <?= $isletmeSimdiAcik ? 'Şu an açık' : 'Şu an kapalı' ?>
            </span>
            <span class="crm-calisma-chevron" aria-hidden="true"></span>
        </span>
    </button>
    <div class="crm-calisma-body" id="calismaSaatleriBody" data-calisma-body hidden>
        <form
            method="post"
            action="<?= e(url('/pages/isletme/calisma_saatleri_guncelle.php')) ?>"
            class="crm-form crm-calisma-panel__form"
        >
            <?= csrf_field() ?>
            <input type="hidden" name="return_to" value="/pages/isletme/index.php#calisma-saatleri">
            <?php
            $idPrefix = 'panel_calisma';
            require __DIR__ . '/../../includes/isletme_calisma_form.php';
            ?>
            <div class="crm-calisma-panel__actions">
                <button class="btn btn-primary" type="submit">Çalışma saatlerini kaydet</button>
            </div>
        </form>
    </div>
</section>

<section class="crm-ads" aria-label="Kampanya alanları">
    <div class="crm-ads__head">
        <h2>Kampanyalar</h2>
        <p class="muted">HızlıGelio duyuru ve fırsatları</p>
    </div>
    <div class="crm-ads__grid">
        <?php foreach ([1, 2, 3, 4] as $alan): ?>
            <?php $ad = $panelReklamlar[$alan]; ?>
            <?php if ($ad): ?>
                <?php
                $tag = !empty($ad['link_url']) ? 'a' : 'div';
                $href = !empty($ad['link_url']) ? ' href="' . e((string) $ad['link_url']) . '" target="_blank" rel="noopener"' : '';
                ?>
                <<?= $tag ?> class="crm-ad-card"<?= $href ?>>
                    <?php if (!empty($ad['gorsel_url'])): ?>
                        <?php $adSrc = reklam_gorsel_src((string) $ad['gorsel_url']); ?>
                        <div class="crm-ad-card__media" style="background-image:url('<?= e($adSrc) ?>')">
                            <img src="<?= e($adSrc) ?>" alt="<?= e((string) $ad['baslik']) ?>">
                        </div>
                    <?php else: ?>
                        <div class="crm-ad-card__media crm-ad-card__media--empty" aria-hidden="true"></div>
                    <?php endif; ?>
                    <div class="crm-ad-card__body">
                        <span class="crm-ad-card__slot">Alan <?= $alan ?></span>
                        <strong><?= e((string) $ad['baslik']) ?></strong>
                        <?php if (!empty($ad['aciklama'])): ?>
                            <p><?= e((string) $ad['aciklama']) ?></p>
                        <?php endif; ?>
                    </div>
                </<?= $tag ?>>
            <?php else: ?>
                <div class="crm-ad-card crm-ad-card--placeholder">
                    <div class="crm-ad-card__media crm-ad-card__media--empty" aria-hidden="true"></div>
                    <div class="crm-ad-card__body">
                        <span class="crm-ad-card__slot">Alan <?= $alan ?></span>
                        <strong>Reklam alanı</strong>
                        <p>Yönetim panelinden içerik eklenecek.</p>
                    </div>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
</section>

<?php require __DIR__ . '/../../includes/isletme_footer.php'; ?>

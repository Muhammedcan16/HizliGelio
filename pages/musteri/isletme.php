<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

$user = current_user();
$id = (int) ($_GET['id'] ?? 0);

if (
    isset($_GET['onizleme']) && (string) $_GET['onizleme'] === '1'
    && $user && ($user['rol'] ?? '') === 'isletme'
    && $id > 0
) {
    $ownId = current_isletme_id($pdo);
    if ($ownId && $ownId === $id) {
        vitrin_onizleme_baslat($id);
    }
}

$onizleme = $id > 0 && vitrin_onizleme_aktif($id);

if ($user && ($user['rol'] ?? '') === 'yonetici' && !yonetim_site_onizlemesi()) {
    redirect(role_home('yonetici'));
}

if ($id < 1) {
    flash('error', 'İşletme bulunamadı.');
    redirect('/pages/musteri/index.php');
}

ensure_isletme_harita_link_column($pdo);
ensure_isletme_calisma_columns($pdo);
ensure_kategoriler_gorsel_column($pdo);
ensure_urun_kampanya_fiyat_column($pdo);

$stmt = $pdo->prepare(
    "SELECT i.*,
            COALESCE(AVG(y.yildiz), 0) AS avg_yildiz,
            COUNT(y.id) AS yorum_sayisi
     FROM isletmeler i
     LEFT JOIN yorumlar y ON y.isletme_id = i.id
     WHERE i.id = ? AND i.durum = 'aktif'
     GROUP BY i.id
     LIMIT 1"
);
$stmt->execute([$id]);
$isletme = $stmt->fetch();

if (!$isletme) {
    flash('error', 'İşletme bulunamadı.');
    redirect('/pages/musteri/index.php');
}

$kategoriId = isset($_GET['kategori']) ? (int) $_GET['kategori'] : 0;
$q = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($q) > 80) {
    $q = mb_substr($q, 0, 80);
}

$katStmt = $pdo->prepare(
    'SELECT DISTINCT k.*
     FROM kategoriler k
     JOIN urunler u ON u.kategori_id = k.id
     WHERE u.isletme_id = ? AND u.aktif = 1 AND k.aktif = 1
     ORDER BY k.sira ASC, k.ad ASC'
);
$katStmt->execute([$id]);
$kategoriler = $katStmt->fetchAll();

$urunSql = 'SELECT u.*, k.ad AS kategori_adi,
            EXISTS (
                SELECT 1 FROM urun_secenek_gruplari g
                JOIN urun_secenekleri s ON s.grup_id = g.id AND s.aktif = 1
                WHERE g.urun_id = u.id
            ) AS has_secenek
            FROM urunler u
            JOIN kategoriler k ON k.id = u.kategori_id
            WHERE u.isletme_id = ? AND u.aktif = 1';
$urunParams = [$id];
if ($kategoriId > 0) {
    $urunSql .= ' AND u.kategori_id = ?';
    $urunParams[] = $kategoriId;
}
if ($q !== '') {
    $urunSql .= ' AND (u.ad LIKE ? OR u.aciklama LIKE ? OR k.ad LIKE ?)';
    $like = '%' . $q . '%';
    array_push($urunParams, $like, $like, $like);
}
$urunSql .= ' ORDER BY k.sira ASC, u.sira ASC, u.ad ASC';
$urunStmt = $pdo->prepare($urunSql);
$urunStmt->execute($urunParams);
$urunler = $urunStmt->fetchAll();
urun_fiyatlarini_hazirla($pdo, $id);
$vitrinRozet = vitrin_rozet_haritasi($pdo, $id);

$gelenKampanya = null;
$kampanyaFiltre = (int) ($_GET['kampanya'] ?? 0);
if ($kampanyaFiltre > 0) {
    ensure_kampanya_plan($pdo);
    $kampanyaStmt = $pdo->prepare(
        'SELECT * FROM isletme_kampanyalar
         WHERE id = ? AND isletme_id = ? AND aktif = 1 AND ' . kampanya_aralik_kosulu() . '
         LIMIT 1'
    );
    $kampanyaStmt->execute([$kampanyaFiltre, $id]);
    $adayKampanya = $kampanyaStmt->fetch();
    if ($adayKampanya) {
        $gelenKampanya = $adayKampanya;
        if ((string) $adayKampanya['kapsam'] === 'secili') {
            $bagStmt = $pdo->prepare('SELECT urun_id FROM isletme_kampanya_urunleri WHERE kampanya_id = ?');
            $bagStmt->execute([(int) $adayKampanya['id']]);
            $izin = [];
            foreach ($bagStmt->fetchAll(PDO::FETCH_COLUMN) as $uid) {
                $izin[(int) $uid] = true;
            }
            $urunler = array_values(array_filter(
                $urunler,
                static fn (array $u): bool => isset($izin[(int) $u['id']])
            ));
            $kategoriler = array_values(array_filter(
                $kategoriler,
                static function (array $kat) use ($urunler): bool {
                    foreach ($urunler as $u) {
                        if ((int) $u['kategori_id'] === (int) $kat['id']) {
                            return true;
                        }
                    }
                    return false;
                }
            ));
        }
    }
}
$kampanyaQuery = $gelenKampanya ? '&kampanya=' . (int) $gelenKampanya['id'] : '';
$qQuery = $q !== '' ? '&q=' . rawurlencode($q) : '';

$urunlerByKat = [];
foreach ($urunler as $urun) {
    $key = (string) $urun['kategori_adi'];
    $urunlerByKat[$key][] = $urun;
}

$yorumStmt = $pdo->prepare(
    'SELECT y.*, k.ad AS musteri_ad
     FROM yorumlar y
     JOIN kullanicilar k ON k.id = y.musteri_id
     WHERE y.isletme_id = ?
     ORDER BY y.created_at DESC
     LIMIT 8'
);
$yorumStmt->execute([$id]);
$yorumlar = $yorumStmt->fetchAll();

$cartLocked = $user && !cart_belongs_to_isletme($id);
$cartIsletmeAdi = null;
if ($cartLocked) {
    $cid = cart_isletme_id();
    if ($cid) {
        $adStmt = $pdo->prepare('SELECT isletme_adi FROM isletmeler WHERE id = ? LIMIT 1');
        $adStmt->execute([$cid]);
        $cartIsletmeAdi = (string) ($adStmt->fetchColumn() ?: '');
    }
}

$haritaLink = normalize_harita_link((string) ($isletme['harita_link'] ?? ''));
$avgYildiz = (float) $isletme['avg_yildiz'];
$yorumSayisi = (int) $isletme['yorum_sayisi'];
$isletmeAcik = isletme_acik_mi($isletme);
$kapaliMesaj = $isletmeAcik ? '' : isletme_kapali_mesaj($isletme);
$calismaOzet = isletme_calisma_ozet($isletme);

$pageTitle = $isletme['isletme_adi'];
$bodyClass = 'page-market page-business';
$headerSearchIsletmeId = $id;
require __DIR__ . '/../../includes/header.php';
?>

<div class="biz-page">
<?php if (!empty($onizleme)): ?>
    <div class="vitrin-onizleme-banner">
        <strong>Vitrin önizleme</strong>
        <span>Müşterilerin gördüğü işletme sayfası · Sepete ekleme kapalı</span>
    </div>
<?php endif; ?>

<?php if (!empty($onizleme)): ?>
    <span class="biz-top__back biz-top__back--static">İşletme vitrini</span>
<?php else: ?>
    <a class="biz-top__back btn btn-ghost btn-sm" href="<?= e(url('/pages/musteri/index.php')) ?>">
        <span aria-hidden="true">←</span> İşletmeler
    </a>
<?php endif; ?>

<?php if (!$isletmeAcik && empty($onizleme)): ?>
    <div class="alert alert-error store-closed-banner" style="margin-bottom:0.85rem">
        <div>
            <strong>İşletme kapalı</strong>
            <p style="margin:0.35rem 0 0"><?= e($kapaliMesaj) ?></p>
        </div>
    </div>
<?php elseif ($cartLocked): ?>
    <div class="alert alert-info cart-lock-banner" style="margin-bottom:0.85rem">
        <div>
            <strong>Sepetin başka işletmede</strong>
            <p style="margin:0.35rem 0 0">
                Sepetinde <?= $cartIsletmeAdi !== '' ? '«' . e($cartIsletmeAdi) . '»' : 'başka bir işletme' ?> ürünleri var.
                Buradan ürün eklemek için önce o siparişi tamamlamalı veya sepeti temizlemelisin.
            </p>
        </div>
        <a class="btn btn-secondary btn-sm" href="<?= e(url('/pages/musteri/sepet.php?cart_lock=1')) ?>">Sepete git</a>
    </div>
<?php endif; ?>

<div class="biz-layout">
    <aside class="biz-col biz-col--info">
        <div class="biz-top__card">
            <div class="biz-top__thumb">
                <img
                    src="<?= e(isletme_logo_url((int) $isletme['id'], $isletme['logo'] ?? null)) ?>"
                    alt="<?= e($isletme['isletme_adi']) ?>"
                >
            </div>
            <div class="biz-top__info">
                <div class="biz-top__type-row">
                    <span class="biz-top__type"><?= e($isletme['isletme_turu']) ?></span>
                    <span class="store-status <?= $isletmeAcik ? 'is-open' : 'is-closed' ?>">
                        <?= $isletmeAcik ? 'Açık' : 'Kapalı' ?>
                    </span>
                </div>
                <h1><?= e($isletme['isletme_adi']) ?></h1>
                <div class="biz-top__meta">
                    <?= stars_html($avgYildiz, $yorumSayisi, 'compact') ?>
                    <span class="biz-top__dot">·</span>
                    <span><?= e($isletme['mahalle']) ?>, <?= e($isletme['ilce']) ?></span>
                </div>
                <?php if ($calismaOzet !== '' && $calismaOzet !== 'Çalışma saatleri henüz belirtilmedi.'): ?>
                    <p class="biz-top__hours"><?= e($calismaOzet) ?></p>
                <?php endif; ?>
                <?php if (!empty($isletme['aciklama'])): ?>
                    <p class="biz-top__desc"><?= e($isletme['aciklama']) ?></p>
                <?php endif; ?>
                <?php if ($haritaLink): ?>
                    <a
                        class="biz-maps-btn"
                        href="<?= e($haritaLink) ?>"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M12 21s7-5.4 7-11a7 7 0 1 0-14 0c0 5.6 7 11 7 11Z" stroke="currentColor" stroke-width="1.8"/>
                            <circle cx="12" cy="10" r="2.4" stroke="currentColor" stroke-width="1.8"/>
                        </svg>
                        Haritada gör
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </aside>

    <div class="biz-col biz-col--menu">
        <?php if ($kategoriler): ?>
            <nav class="biz-cats" aria-label="Menü kategorileri">
                <a class="biz-cat-tile<?= $kategoriId === 0 ? ' is-active' : '' ?>" href="<?= e(url('/pages/musteri/isletme.php?id=' . $id . $kampanyaQuery . $qQuery)) ?>">
                    <span class="biz-cat-tile__img biz-cat-tile__img--all">Tümü</span>
                    <span class="biz-cat-tile__label">Tümü</span>
                </a>
                <?php foreach ($kategoriler as $kat): ?>
                    <a
                        class="biz-cat-tile<?= $kategoriId === (int) $kat['id'] ? ' is-active' : '' ?>"
                        href="<?= e(url('/pages/musteri/isletme.php?id=' . $id . '&kategori=' . (int) $kat['id'] . $kampanyaQuery . $qQuery)) ?>"
                    >
                        <img
                            class="biz-cat-tile__img"
                            src="<?= e(kategori_gorsel((string) $kat['ad'], (int) $kat['id'], $kat['gorsel'] ?? null)) ?>"
                            alt="<?= e($kat['ad']) ?>"
                            loading="lazy"
                        >
                        <span class="biz-cat-tile__label"><?= e($kat['ad']) ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>

        <section class="biz-menu">
            <?php if ($gelenKampanya): ?>
                <?php
                $girisIndirim = kampanya_indirim_metni((string) ($gelenKampanya['indirim_tip'] ?? 'yuzde'), (float) ($gelenKampanya['indirim_deger'] ?? 0));
                $girisKapsam = (string) ($gelenKampanya['kapsam'] ?? 'hepsi') === 'secili' ? 'Seçili ürünlerde geçerli' : 'Tüm ürünlerde geçerli';
                ?>
                <div class="kampanya-giris">
                    <strong><?= e((string) $gelenKampanya['baslik']) ?></strong>
                    <p>
                        <?= e($girisIndirim !== '' ? $girisIndirim : (string) ($gelenKampanya['badge'] ?? 'İndirim')) ?>
                        · <?= e($girisKapsam) ?>
                        <?php if (trim((string) ($gelenKampanya['aciklama'] ?? '')) !== ''): ?>
                            · <?= e((string) $gelenKampanya['aciklama']) ?>
                        <?php endif; ?>
                    </p>
                </div>
            <?php endif; ?>
            <div class="biz-menu__head">
                <h2>
                    <?php if ($q !== ''): ?>
                        Arama: “<?= e($q) ?>”
                    <?php elseif ($gelenKampanya): ?>
                        Kampanyalı ürünler
                    <?php else: ?>
                        Menü
                    <?php endif; ?>
                </h2>
                <span class="muted">
                    <?= count($urunler) ?> ürün
                    <?php if ($q !== ''): ?>
                        · <a href="<?= e(url('/pages/musteri/isletme.php?id=' . $id . ($kategoriId > 0 ? '&kategori=' . $kategoriId : '') . $kampanyaQuery)) ?>">Temizle</a>
                    <?php endif; ?>
                </span>
            </div>

            <?php if (!$urunler): ?>
                <div class="panel"><p class="muted">
                    <?php if ($q !== ''): ?>
                        “<?= e($q) ?>” için bu işletmede ürün bulunamadı.
                    <?php elseif ($gelenKampanya): ?>
                        Bu kampanyada gösterilecek ürün yok.
                    <?php else: ?>
                        Bu işletmede listelenecek ürün yok.
                    <?php endif; ?>
                </p></div>
            <?php else: ?>
                <?php foreach ($urunlerByKat as $katAdi => $katUrunleri): ?>
                    <div class="menu-section">
                        <?php if ($kategoriId === 0 && count($urunlerByKat) > 1): ?>
                            <h3 class="menu-section__title"><?= e($katAdi) ?></h3>
                        <?php endif; ?>
                        <div class="menu-list">
                            <?php foreach ($katUrunleri as $urun): ?>
                                <?php
                                $detailUrl = url('/pages/musteri/urun.php?id=' . (int) $urun['id']);
                                $stokVar = (int) $urun['stok'] > 0;
                                $ozellestir = (int) ($urun['has_secenek'] ?? 0) === 1;
                                $urunAciklama = trim((string) ($urun['aciklama'] ?? ''));
                                ?>
                                <article class="menu-item<?= !$stokVar ? ' is-disabled' : '' ?>">
                                    <a class="menu-item__media" href="<?= e($detailUrl) ?>">
                                        <img
                                            src="<?= e(urun_gorsel((string) $urun['ad'], (int) $urun['id'], $urun['gorsel'] ?? null)) ?>"
                                            alt="<?= e($urun['ad']) ?>"
                                            loading="lazy"
                                        >
                                    </a>
                                    <div class="menu-item__body">
                                        <a class="menu-item__title" href="<?= e($detailUrl) ?>">
                                            <h3><?= e($urun['ad']) ?></h3>
                                            <?php $urunRozet = vitrin_urun_rozeti($vitrinRozet, (int) $urun['id']); ?>
                                            <?php if ($urunRozet !== ''): ?>
                                                <span class="menu-item__tag menu-item__tag--kampanya"><?= e($urunRozet) ?></span>
                                            <?php endif; ?>
                                            <?php if ($ozellestir): ?>
                                                <span class="menu-item__tag">Özel</span>
                                            <?php endif; ?>
                                        </a>
                                        <?php if ($urunAciklama !== ''): ?>
                                            <p><?= e($urunAciklama) ?></p>
                                        <?php endif; ?>
                                        <div class="menu-item__footer">
                                            <?php
                                            $satisFiyat = urun_satis_fiyat($urun);
                                            $normalFiyat = (float) $urun['fiyat'];
                                            ?>
                                            <strong class="menu-item__prices">
                                                <?php if ($satisFiyat < $normalFiyat): ?>
                                                    <span class="menu-item__price-old"><?= e(money($normalFiyat)) ?></span>
                                                    <span class="menu-item__price-now"><?= e(money($satisFiyat)) ?></span>
                                                    <?php if ($normalFiyat > 0): ?>
                                                        <span class="menu-item__deal">-%<?= (int) round((1 - $satisFiyat / $normalFiyat) * 100) ?></span>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="menu-item__price-now"><?= e(money($satisFiyat)) ?></span>
                                                <?php endif; ?>
                                            </strong>
                                            <?php if (!$stokVar): ?>
                                                <span class="badge badge-iptal">Tükendi</span>
                                            <?php elseif (!empty($onizleme)): ?>
                                                <div class="menu-item__actions">
                                                    <a class="menu-item__btn menu-item__btn--ghost" href="<?= e($detailUrl) ?>">İncele</a>
                                                </div>
                                            <?php elseif (!$isletmeAcik): ?>
                                                <div class="menu-item__actions">
                                                    <a class="menu-item__btn menu-item__btn--ghost" href="<?= e($detailUrl) ?>">İncele</a>
                                                    <button
                                                        class="menu-item__btn menu-item__btn--add is-disabled"
                                                        type="button"
                                                        disabled
                                                        title="<?= e($kapaliMesaj) ?>"
                                                        aria-label="İşletme kapalı"
                                                    >+</button>
                                                </div>
                                            <?php else: ?>
                                                <div class="menu-item__actions">
                                                    <a class="menu-item__btn menu-item__btn--ghost" href="<?= e($detailUrl) ?>">İncele</a>
                                                    <?php if ($cartLocked): ?>
                                                        <a class="menu-item__btn menu-item__btn--add" href="<?= e(url('/pages/musteri/sepet.php?cart_lock=1')) ?>" aria-label="Sepete ekle">+</a>
                                                    <?php elseif ($ozellestir): ?>
                                                        <a class="menu-item__btn menu-item__btn--add" href="<?= e($detailUrl) ?>" aria-label="Özelleştir ve ekle">+</a>
                                                    <?php else: ?>
                                                        <form
                                                            method="post"
                                                            action="<?= e(url('/pages/musteri/sepet_ekle.php')) ?>"
                                                            class="menu-item__add"
                                                        >
                                                            <?= csrf_field() ?>
                                                            <input type="hidden" name="urun_id" value="<?= (int) $urun['id'] ?>">
                                                            <input type="hidden" name="adet" value="1">
                                                            <input type="hidden" name="return_to" value="<?= e('/pages/musteri/isletme.php?id=' . $id . ($kategoriId > 0 ? '&kategori=' . $kategoriId : '') . $kampanyaQuery . $qQuery) ?>">
                                                            <button
                                                                class="menu-item__btn menu-item__btn--add"
                                                                type="submit"
                                                                aria-label="Sepete ekle"
                                                                <?= !$user ? 'data-require-auth data-auth-message="Sepete eklemek için giriş yapmalısın."' : '' ?>
                                                            >+</button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    </div>

    <aside class="biz-col biz-col--reviews">
        <section class="biz-reviews">
            <div class="biz-menu__head biz-reviews__head">
                <h2>Yorumlar</h2>
                <div class="biz-reviews__avg">
                    <?= stars_html($avgYildiz, $yorumSayisi, 'compact') ?>
                </div>
            </div>
            <?php if (!$yorumlar): ?>
                <div class="panel"><p class="muted">Henüz yorum yok.</p></div>
            <?php else: ?>
                <div class="review-list">
                    <?php foreach ($yorumlar as $yorum): ?>
                        <article class="review-card">
                            <div class="review-card__head">
                                <strong><?= e($yorum['musteri_ad']) ?></strong>
                                <?= stars_html((float) $yorum['yildiz'], 0) ?>
                            </div>
                            <?php if (!empty($yorum['yorum'])): ?>
                                <p><?= e($yorum['yorum']) ?></p>
                            <?php endif; ?>
                            <?php if (!empty($yorum['cevap'])): ?>
                                <div class="review-reply">
                                    <strong>İşletme yanıtı</strong>
                                    <p><?= e((string) $yorum['cevap']) ?></p>
                                </div>
                            <?php endif; ?>
                            <p class="muted" style="margin:0"><?= e(date('d.m.Y', strtotime((string) $yorum['created_at']))) ?></p>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </aside>
</div>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>

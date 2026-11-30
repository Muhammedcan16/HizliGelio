<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

$user = current_user();
$id = (int) ($_GET['id'] ?? 0);

// Önizleme oturumu (panel iframe)
$previewOwn = false;
if ($user && ($user['rol'] ?? '') === 'isletme' && $id > 0 && vitrin_onizleme_aktif()) {
    $ownId = current_isletme_id($pdo);
    if ($ownId) {
        $chk = $pdo->prepare('SELECT isletme_id FROM urunler WHERE id = ? LIMIT 1');
        $chk->execute([$id]);
        $previewOwn = (int) $chk->fetchColumn() === $ownId && vitrin_onizleme_aktif($ownId);
    }
}

if ($user && ($user['rol'] ?? '') === 'yonetici' && !yonetim_site_onizlemesi()) {
    redirect(role_home('yonetici'));
}

$onizleme = $previewOwn;

if ($id < 1) {
    flash('error', 'Ürün bulunamadı.');
    redirect('/pages/musteri/index.php');
}

ensure_urun_kampanya_fiyat_column($pdo);
ensure_isletme_calisma_columns($pdo);

$stmt = $pdo->prepare(
    'SELECT u.*, k.ad AS kategori_adi,
            i.id AS isletme_id_ref,
            i.isletme_adi, i.isletme_turu, i.aciklama AS isletme_aciklama, i.logo,
            i.il, i.ilce, i.mahalle, i.durum AS isletme_durum,
            i.calisma_saatleri, i.manuel_kapali,
            COALESCE(AVG(y.yildiz), 0) AS avg_yildiz,
            COUNT(y.id) AS yorum_sayisi
     FROM urunler u
     JOIN kategoriler k ON k.id = u.kategori_id
     JOIN isletmeler i ON i.id = u.isletme_id
     LEFT JOIN yorumlar y ON y.isletme_id = i.id
     WHERE u.id = ? AND u.aktif = 1
     GROUP BY u.id
     LIMIT 1'
);
$stmt->execute([$id]);
$urun = $stmt->fetch();

if (!$urun) {
    flash('error', 'Ürün bulunamadı.');
    redirect('/pages/musteri/index.php');
}

$gruplar = urun_secenek_gruplari($pdo, $id);
$isletmeId = (int) $urun['isletme_id'];
urun_fiyatlarini_hazirla($pdo, $isletmeId);
$vitrinRozet = vitrin_rozet_haritasi($pdo, $isletmeId);
$urunRozet = vitrin_urun_rozeti($vitrinRozet, (int) $urun['id']);
$returnTo = '/pages/musteri/urun.php?id=' . $id;
$stokVar = (int) $urun['stok'] > 0;
$urunAciklama = trim((string) ($urun['aciklama'] ?? ''));
$cartLocked = $user && !cart_belongs_to_isletme($isletmeId);
$cartIsletmeAdi = null;
if ($cartLocked) {
    $cid = cart_isletme_id();
    if ($cid) {
        $adStmt = $pdo->prepare('SELECT isletme_adi FROM isletmeler WHERE id = ? LIMIT 1');
        $adStmt->execute([$cid]);
        $cartIsletmeAdi = (string) ($adStmt->fetchColumn() ?: '');
    }
}

$isletmeAcik = isletme_acik_mi([
    'durum' => (string) ($urun['isletme_durum'] ?? 'aktif'),
    'calisma_saatleri' => $urun['calisma_saatleri'] ?? null,
    'manuel_kapali' => $urun['manuel_kapali'] ?? 0,
]);
$kapaliMesaj = $isletmeAcik ? '' : isletme_kapali_mesaj([
    'calisma_saatleri' => $urun['calisma_saatleri'] ?? null,
    'manuel_kapali' => $urun['manuel_kapali'] ?? 0,
]);

$pageTitle = $urun['ad'];
$bodyClass = 'page-market page-product';

$ilgiliStmt = $pdo->prepare(
    'SELECT u.*,
            EXISTS (
                SELECT 1 FROM urun_secenek_gruplari g
                JOIN urun_secenekleri s ON s.grup_id = g.id AND s.aktif = 1
                WHERE g.urun_id = u.id
            ) AS has_secenek
     FROM urunler u
     WHERE u.isletme_id = ?
       AND u.kategori_id = ?
       AND u.aktif = 1
       AND u.id <> ?
     ORDER BY u.sira ASC, u.ad ASC
     LIMIT 12'
);
$ilgiliStmt->execute([$isletmeId, (int) $urun['kategori_id'], $id]);
$ilgiliUrunler = $ilgiliStmt->fetchAll();

require __DIR__ . '/../../includes/header.php';
?>

<div class="product-page">
<?php if (!empty($onizleme)): ?>
    <div class="vitrin-onizleme-banner">
        <strong>Vitrin önizleme</strong>
        <span>Ürün detayı · Sepete ekleme kapalı</span>
    </div>
<?php endif; ?>

<a class="product-shop" href="<?= e(url('/pages/musteri/isletme.php?id=' . $isletmeId)) ?>">
    <img
        class="product-shop__logo"
        src="<?= e(isletme_logo_url($isletmeId, $urun['logo'] ?? null)) ?>"
        alt="<?= e($urun['isletme_adi']) ?>"
    >
    <span class="product-shop__meta">
        <strong><?= e($urun['isletme_adi']) ?></strong>
        <small>
            <?= e($urun['isletme_turu']) ?>
            · <?= e($urun['mahalle']) ?>, <?= e($urun['ilce']) ?>
            · <span class="store-status store-status--inline <?= $isletmeAcik ? 'is-open' : 'is-closed' ?>"><?= $isletmeAcik ? 'Açık' : 'Kapalı' ?></span>
        </small>
    </span>
    <span class="product-shop__chevron" aria-hidden="true">›</span>
</a>

<?php if (!$isletmeAcik && empty($onizleme)): ?>
    <div class="alert alert-error store-closed-banner">
        <div>
            <strong>İşletme kapalı</strong>
            <p style="margin:0.35rem 0 0"><?= e($kapaliMesaj) ?></p>
        </div>
    </div>
<?php elseif ($cartLocked): ?>
    <div class="alert alert-info cart-lock-banner">
        <div>
            <strong>Sepetin başka bir işletmede dolu</strong>
            <p style="margin:0.35rem 0 0">
                Şu an sepetinde <?= $cartIsletmeAdi !== '' ? '«' . e($cartIsletmeAdi) . '»' : 'başka bir işletme' ?> ürünleri var.
                Aynı anda 2 işletmeden sipariş verilemez. Önce o siparişi tamamla veya sepeti temizle.
            </p>
        </div>
        <a class="btn btn-secondary btn-sm" href="<?= e(url('/pages/musteri/sepet.php?cart_lock=1')) ?>">Sepete git</a>
    </div>
<?php endif; ?>

<div class="product-detail">
    <div class="product-detail__media">
        <img
            src="<?= e(urun_gorsel((string) $urun['ad'], (int) $urun['id'], $urun['gorsel'] ?? null)) ?>"
            alt="<?= e($urun['ad']) ?>"
        >
        <span class="product-detail__cat"><?= e($urun['kategori_adi']) ?></span>
    </div>

    <div class="product-detail__main">
        <div class="product-detail__head">
            <div class="product-detail__titles">
                <h1><?= e($urun['ad']) ?></h1>
                <?php if ($urunRozet !== ''): ?>
                    <span class="menu-item__tag menu-item__tag--kampanya"><?= e($urunRozet) ?></span>
                <?php endif; ?>
                <?php if ($urunAciklama !== ''): ?>
                    <p class="product-detail__desc"><?= e($urunAciklama) ?></p>
                <?php endif; ?>
            </div>
            <?php
            $urunSatis = urun_satis_fiyat($urun);
            $urunNormal = (float) $urun['fiyat'];
            ?>
            <p class="product-detail__price" id="productBasePrice" data-base="<?= e((string) $urunSatis) ?>">
                <?php if ($urunSatis < $urunNormal): ?>
                    <span class="menu-item__price-old"><?= e(money($urunNormal)) ?></span>
                <?php endif; ?>
                <?= e(money($urunSatis)) ?>
            </p>
        </div>

        <?php if (!$stokVar): ?>
            <div class="product-stockout">
                <p>Bu ürün şu an stokta yok.</p>
            </div>
        <?php else: ?>
            <form
                method="post"
                action="<?= e(url('/pages/musteri/sepet_ekle.php')) ?>"
                class="product-customize"
                id="productCustomizeForm"
            >
                <?= csrf_field() ?>
                <input type="hidden" name="urun_id" value="<?= (int) $urun['id'] ?>">
                <input type="hidden" name="return_to" value="<?= e('/pages/musteri/isletme.php?id=' . $isletmeId) ?>">

                <?php foreach ($gruplar as $block): ?>
                    <?php
                    $grup = $block['grup'];
                    $grupId = (int) $grup['id'];
                    $isTek = (string) $grup['tip'] === 'tek';
                    $zorunlu = (int) $grup['zorunlu'] === 1;
                    ?>
                    <fieldset class="option-group">
                        <legend>
                            <?= e($grup['baslik']) ?>
                            <?php if ($zorunlu): ?>
                                <span class="option-group__req">Zorunlu</span>
                            <?php else: ?>
                                <span class="option-group__opt">İsteğe bağlı</span>
                            <?php endif; ?>
                        </legend>
                        <div class="option-list">
                            <?php foreach ($block['secenekler'] as $i => $secenek): ?>
                                <?php
                                $sid = (int) $secenek['id'];
                                $inputId = 'opt_' . $sid;
                                $fark = (float) $secenek['fiyat_farki'];
                                ?>
                                <label class="option-row" for="<?= e($inputId) ?>">
                                    <span class="option-row__left">
                                        <input
                                            type="<?= $isTek ? 'radio' : 'checkbox' ?>"
                                            name="<?= $isTek ? 'secenek_grup_' . $grupId : 'secenek[]' ?>"
                                            id="<?= e($inputId) ?>"
                                            value="<?= $sid ?>"
                                            data-price="<?= e((string) $fark) ?>"
                                            <?= $isTek && $zorunlu && $i === 0 ? 'checked' : '' ?>
                                            <?= $isTek && $zorunlu ? 'required' : '' ?>
                                        >
                                        <span class="option-row__name"><?= e($secenek['ad']) ?></span>
                                    </span>
                                    <span class="option-row__price">
                                        <?php if ($fark > 0): ?>
                                            +<?= e(money($fark)) ?>
                                        <?php elseif ($fark < 0): ?>
                                            <?= e(money($fark)) ?>
                                        <?php else: ?>
                                            <span class="muted">Ücretsiz</span>
                                        <?php endif; ?>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                <?php endforeach; ?>

                <div class="product-buybar">
                    <div class="qty-stepper">
                        <button type="button" class="qty-stepper__btn" data-qty="-1" aria-label="Azalt">−</button>
                        <input type="number" name="adet" id="urunAdet" min="1" max="<?= max(1, (int) $urun['stok']) ?>" value="1" readonly>
                        <button type="button" class="qty-stepper__btn" data-qty="1" aria-label="Artır">+</button>
                    </div>
                    <?php if (!empty($onizleme)): ?>
                        <button class="btn btn-secondary product-buybar__cta" type="button" disabled>
                            Önizleme
                            <strong id="productTotalPrice"><?= e(money($urunSatis)) ?></strong>
                        </button>
                    <?php elseif (!$isletmeAcik): ?>
                        <button class="btn btn-secondary product-buybar__cta" type="button" disabled title="<?= e($kapaliMesaj) ?>">
                            İşletme kapalı
                            <strong id="productTotalPrice"><?= e(money($urunSatis)) ?></strong>
                        </button>
                    <?php elseif ($cartLocked): ?>
                        <a class="btn btn-secondary product-buybar__cta" href="<?= e(url('/pages/musteri/sepet.php?cart_lock=1')) ?>">
                            Sepete git
                        </a>
                    <?php else: ?>
                        <button
                            class="btn btn-primary product-buybar__cta"
                            type="submit"
                            <?= !$user ? 'data-require-auth data-auth-message="Sepete eklemek için giriş yapmalısın."' : '' ?>
                        >
                            Sepete ekle
                            <strong id="productTotalPrice"><?= e(money($urunSatis)) ?></strong>
                        </button>
                    <?php endif; ?>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if ($ilgiliUrunler): ?>
    <section class="related-products">
        <div class="biz-menu__head">
            <div>
                <h2>Aynı kategoriden</h2>
                <p class="muted" style="margin:0.2rem 0 0">
                    <?= e($urun['isletme_adi']) ?> · <?= e($urun['kategori_adi']) ?>
                </p>
            </div>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('/pages/musteri/isletme.php?id=' . $isletmeId . '&kategori=' . (int) $urun['kategori_id'])) ?>">
                Tümünü gör
            </a>
        </div>
        <div class="menu-list">
            <?php foreach ($ilgiliUrunler as $ilgili): ?>
                <?php
                $detailUrl = url('/pages/musteri/urun.php?id=' . (int) $ilgili['id']);
                $stokIlgili = (int) $ilgili['stok'] > 0;
                $ozellestir = (int) ($ilgili['has_secenek'] ?? 0) === 1;
                $ilgiliAciklama = trim((string) ($ilgili['aciklama'] ?? ''));
                ?>
                <article class="menu-item<?= !$stokIlgili ? ' is-disabled' : '' ?>">
                    <a class="menu-item__media" href="<?= e($detailUrl) ?>">
                        <img
                            src="<?= e(urun_gorsel((string) $ilgili['ad'], (int) $ilgili['id'], $ilgili['gorsel'] ?? null)) ?>"
                            alt="<?= e($ilgili['ad']) ?>"
                            loading="lazy"
                        >
                    </a>
                    <div class="menu-item__body">
                        <a class="menu-item__title" href="<?= e($detailUrl) ?>">
                            <h3><?= e($ilgili['ad']) ?></h3>
                            <?php if ($ozellestir): ?>
                                <span class="menu-item__tag">Özelleştir</span>
                            <?php endif; ?>
                        </a>
                        <?php if ($ilgiliAciklama !== ''): ?>
                            <p><?= e($ilgiliAciklama) ?></p>
                        <?php endif; ?>
                        <div class="menu-item__footer">
                            <?php
                            $ilgiliSatis = urun_satis_fiyat($ilgili);
                            $ilgiliNormal = (float) $ilgili['fiyat'];
                            ?>
                            <strong>
                                <?php if ($ilgiliSatis < $ilgiliNormal): ?>
                                    <span class="menu-item__price-old"><?= e(money($ilgiliNormal)) ?></span>
                                <?php endif; ?>
                                <?= e(money($ilgiliSatis)) ?>
                            </strong>
                            <?php if (!$stokIlgili): ?>
                                <span class="badge badge-iptal">Tükendi</span>
                            <?php else: ?>
                                <a class="btn btn-primary btn-sm" href="<?= e($detailUrl) ?>">
                                    <?= $ozellestir ? 'Seçenekler' : 'İncele / Ekle' ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>

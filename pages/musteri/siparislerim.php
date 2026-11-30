<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('musteri');

$user = current_user();

$stmt = $pdo->prepare(
    'SELECT s.*, i.isletme_adi,
            y.id AS yorum_id, y.yildiz AS yorum_yildiz
     FROM siparisler s
     JOIN isletmeler i ON i.id = s.isletme_id
     LEFT JOIN yorumlar y ON y.siparis_id = s.id
     WHERE s.musteri_id = ?
     ORDER BY s.created_at DESC'
);
$stmt->execute([$user['id']]);
$siparisler = $stmt->fetchAll();

$kalemStmt = $pdo->prepare(
    'SELECT * FROM siparis_kalemleri WHERE siparis_id = ? ORDER BY id ASC'
);

$aktifDurumlar = ['beklemede', 'hazirlaniyor', 'yolda'];
$timeline = [
    'hazirlaniyor' => 'Hazırlanıyor',
    'yolda' => 'Yolda',
    'teslim' => 'Teslim',
];
$timelineKeys = array_keys($timeline);

$filtre = (string) ($_GET['f'] ?? 'tumu');
if (!in_array($filtre, ['tumu', 'aktif', 'gecmis'], true)) {
    $filtre = 'tumu';
}

$filtreli = array_values(array_filter($siparisler, static function (array $s) use ($filtre, $aktifDurumlar): bool {
    $durum = (string) $s['durum'];
    if ($filtre === 'aktif') {
        return in_array($durum, $aktifDurumlar, true);
    }
    if ($filtre === 'gecmis') {
        return !in_array($durum, $aktifDurumlar, true);
    }
    return true;
}));

$aktifSayisi = 0;
$iletisimGoster = false;
foreach ($siparisler as $s) {
    if (in_array((string) $s['durum'], $aktifDurumlar, true)) {
        $aktifSayisi++;
        $iletisimGoster = true;
    } elseif (siparis_teslim_iletisim_kalan($s) > 0) {
        $iletisimGoster = true;
    }
}

$pageTitle = 'Siparişlerim';
$bodyClass = 'page-orders';
require __DIR__ . '/../../includes/header.php';
?>

<section class="orders-page">
    <header class="orders-hero">
        <div class="orders-hero__copy">
            <p class="orders-hero__eyebrow">Hesabım</p>
            <h1>Siparişlerim</h1>
            <p class="orders-hero__lead">Aktif teslimatların ve geçmiş siparişlerin tek yerde.</p>
        </div>
        <?php if ($siparisler): ?>
            <div class="orders-hero__stats" aria-label="Özet">
                <div class="orders-stat">
                    <strong><?= count($siparisler) ?></strong>
                    <span>Toplam</span>
                </div>
                <div class="orders-stat<?= $aktifSayisi > 0 ? ' orders-stat--live' : '' ?>">
                    <strong><?= $aktifSayisi ?></strong>
                    <span>Aktif</span>
                </div>
            </div>
        <?php endif; ?>
    </header>

    <?php if ($siparisler): ?>
        <nav class="orders-tabs" aria-label="Sipariş filtresi">
            <a class="orders-tab<?= $filtre === 'tumu' ? ' is-active' : '' ?>" href="<?= e(url('/pages/musteri/siparislerim.php')) ?>">Tümü</a>
            <a class="orders-tab<?= $filtre === 'aktif' ? ' is-active' : '' ?>" href="<?= e(url('/pages/musteri/siparislerim.php?f=aktif')) ?>">
                Aktif
                <?php if ($aktifSayisi > 0): ?><em><?= $aktifSayisi ?></em><?php endif; ?>
            </a>
            <a class="orders-tab<?= $filtre === 'gecmis' ? ' is-active' : '' ?>" href="<?= e(url('/pages/musteri/siparislerim.php?f=gecmis')) ?>">Geçmiş</a>
        </nav>
    <?php endif; ?>

    <?php if (!$siparisler): ?>
        <div class="orders-empty panel">
            <div class="orders-empty__icon" aria-hidden="true">
                <svg width="40" height="40" viewBox="0 0 24 24" fill="none"><path d="M4 7h16l-1.2 12.2A2 2 0 0 1 16.81 21H7.19a2 2 0 0 1-1.99-1.8L4 7Zm4-3h8l1 3H7l1-3Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M9 11v6M15 11v6" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
            </div>
            <h2>Henüz siparişin yok</h2>
            <p>Yakınındaki işletmelerden ilk siparişini ver, buradan takip et.</p>
            <a class="btn btn-primary" href="<?= e(url('/pages/musteri/index.php')) ?>">Keşfetmeye başla</a>
        </div>
    <?php elseif (!$filtreli): ?>
        <div class="orders-empty panel orders-empty--soft">
            <h2>Bu filtrede sipariş yok</h2>
            <p>Diğer sekmelere bakabilir veya yeni sipariş verebilirsin.</p>
            <a class="btn btn-ghost" href="<?= e(url('/pages/musteri/siparislerim.php')) ?>">Tümünü göster</a>
        </div>
    <?php else: ?>
        <div class="orders-list">
            <?php foreach ($filtreli as $siparis): ?>
                <?php
                $kalemStmt->execute([(int) $siparis['id']]);
                $kalemler = $kalemStmt->fetchAll();
                $durum = (string) $siparis['durum'];
                if ($durum === 'beklemede') {
                    $durum = 'hazirlaniyor';
                }
                $isAktif = in_array($durum, ['hazirlaniyor', 'yolda'], true);
                $yorumYapilabilir = $durum === 'teslim' && empty($siparis['yorum_id']);
                $stepIndex = array_search($durum === 'iptal' ? '' : $durum, $timelineKeys, true);
                if ($stepIndex === false) {
                    $stepIndex = -1;
                }
                $kalemOzeti = count($kalemler) . ' ürün';
                $odemeLabel = odeme_yontemi_label((string) ($siparis['odeme_yontemi'] ?? ''));
                $indirim = (float) ($siparis['indirim_tutari'] ?? 0);
                $kapali = $filtre === 'tumu' && !$isAktif;
                $detayId = 'order-detail-' . (int) $siparis['id'];
                $iletisimKalan = siparis_teslim_iletisim_kalan($siparis);
                $iletisimAcik = $isAktif || $iletisimKalan > 0;
                $iletisimBitis = $iletisimKalan > 0 ? time() + $iletisimKalan : 0;
                ?>
                <article class="order-card<?= $isAktif ? ' order-card--live' : '' ?><?= $durum === 'iptal' ? ' order-card--cancel' : '' ?><?= $kapali ? ' order-card--fold' : '' ?>">
                    <header class="order-card__head">
                        <div class="order-card__identity">
                            <a class="order-card__store" href="<?= e(url('/pages/musteri/isletme.php?id=' . (int) $siparis['isletme_id'])) ?>">
                                <?= e((string) $siparis['isletme_adi']) ?>
                            </a>
                            <p class="order-card__meta">
                                <span>#<?= (int) $siparis['id'] ?></span>
                                <span aria-hidden="true">·</span>
                                <time datetime="<?= e(date('c', strtotime((string) $siparis['created_at']))) ?>">
                                    <?= e(date('d.m.Y H:i', strtotime((string) $siparis['created_at']))) ?>
                                </time>
                                <span aria-hidden="true">·</span>
                                <span><?= e($kalemOzeti) ?></span>
                            </p>
                        </div>
                        <div class="order-card__aside">
                            <span class="badge badge-<?= e($durum) ?>"><?= e(durum_label($durum)) ?></span>
                            <strong class="order-card__total"><?= e(money((float) $siparis['toplam'])) ?></strong>
                            <?php if ($kapali): ?>
                                <button
                                    type="button"
                                    class="order-card__expand"
                                    aria-expanded="false"
                                    aria-controls="<?= e($detayId) ?>"
                                >
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m6 9 6 6 6-6" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                    <span class="visually-hidden">Detayı göster</span>
                                </button>
                            <?php endif; ?>
                        </div>
                    </header>

                    <?php if ($kapali): ?>
                        <div class="order-card__panel" id="<?= e($detayId) ?>">
                            <div class="order-card__panel-inner">
                    <?php endif; ?>

                    <?php if ($durum !== 'iptal'): ?>
                        <ol class="order-track" aria-label="Sipariş durumu">
                            <?php foreach ($timeline as $key => $label): ?>
                                <?php
                                $idx = array_search($key, $timelineKeys, true);
                                $done = $stepIndex >= $idx;
                                $current = $stepIndex === $idx && $durum !== 'teslim';
                                ?>
                                <li class="order-track__step<?= $done ? ' is-done' : '' ?><?= $current ? ' is-current' : '' ?>">
                                    <span class="order-track__dot" aria-hidden="true"></span>
                                    <span class="order-track__label"><?= e($label) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>

                    <ul class="order-items">
                        <?php foreach ($kalemler as $kalem): ?>
                            <?php
                            $lineTotal = (float) $kalem['birim_fiyat'] * (int) $kalem['adet'];
                            ?>
                            <li class="order-item">
                                <span class="order-item__qty" aria-hidden="true"><?= (int) $kalem['adet'] ?>×</span>
                                <div class="order-item__body">
                                    <strong><?= e((string) $kalem['urun_adi']) ?></strong>
                                    <?php if (!empty($kalem['secenekler'])): ?>
                                        <small><?= e((string) $kalem['secenekler']) ?></small>
                                    <?php endif; ?>
                                </div>
                                <span class="order-item__price"><?= e(money($lineTotal)) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>

                    <div class="order-facts">
                        <div class="order-fact">
                            <span class="order-fact__label">Teslimat</span>
                            <p><?= e((string) $siparis['teslimat_adresi']) ?></p>
                        </div>
                        <div class="order-fact">
                            <span class="order-fact__label">Ödeme</span>
                            <p>
                                <?= e($odemeLabel) ?>
                                <?php if (!empty($siparis['kart_son4'])): ?>
                                    <span class="order-fact__card">•••• <?= e((string) $siparis['kart_son4']) ?></span>
                                <?php endif; ?>
                            </p>
                        </div>
                        <?php if (!empty($siparis['notlar'])): ?>
                            <div class="order-fact order-fact--note">
                                <span class="order-fact__label">Not</span>
                                <p><?= e((string) $siparis['notlar']) ?></p>
                            </div>
                        <?php endif; ?>
                        <?php if ($indirim > 0 || !empty($siparis['kupon_kodu'])): ?>
                            <div class="order-fact">
                                <span class="order-fact__label">İndirim</span>
                                <p>
                                    <?php if (!empty($siparis['kupon_kodu'])): ?>
                                        <?= e((string) $siparis['kupon_kodu']) ?>
                                    <?php endif; ?>
                                    <?php if ($indirim > 0): ?>
                                        <span class="order-fact__discount">−<?= e(money($indirim)) ?></span>
                                    <?php endif; ?>
                                </p>
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($siparis['yorum_id'])): ?>
                        <div class="order-review order-review--done">
                            <div class="order-review__done-icon" aria-hidden="true">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="m5 13 4 4L19 7" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </div>
                            <div class="order-review__done-body">
                                <strong>Değerlendirmen kaydedildi</strong>
                                <?= stars_html((float) $siparis['yorum_yildiz'], 0) ?>
                            </div>
                        </div>
                    <?php elseif ($yorumYapilabilir): ?>
                        <form method="post" action="<?= e(url('/pages/musteri/yorum_ekle.php')) ?>" class="order-review">
                            <?= csrf_field() ?>
                            <input type="hidden" name="siparis_id" value="<?= (int) $siparis['id'] ?>">

                            <div class="order-review__head">
                                <div>
                                    <p class="order-review__eyebrow">Geri bildirim</p>
                                    <strong>Siparişi değerlendir</strong>
                                </div>
                                <span class="order-review__optional">İsteğe bağlı</span>
                            </div>

                            <fieldset class="order-review__stars">
                                <legend class="order-review__legend">Puanın</legend>
                                <div class="star-input" role="radiogroup" aria-label="Yıldız puanı">
                                    <?php for ($i = 5; $i >= 1; $i--): ?>
                                        <input
                                            type="radio"
                                            name="yildiz"
                                            id="y<?= (int) $siparis['id'] ?>_<?= $i ?>"
                                            value="<?= $i ?>"
                                            required
                                        >
                                        <label for="y<?= (int) $siparis['id'] ?>_<?= $i ?>" title="<?= $i ?> yıldız">
                                            <span class="star-input__glyph" aria-hidden="true">★</span>
                                            <span class="visually-hidden"><?= $i ?> yıldız</span>
                                        </label>
                                    <?php endfor; ?>
                                </div>
                                <p class="order-review__star-hint" data-star-hint>1–5 yıldız seç</p>
                            </fieldset>

                            <label class="order-review__composer" for="yorum_<?= (int) $siparis['id'] ?>">
                                <span class="order-review__composer-label">Yorumun</span>
                                <textarea
                                    id="yorum_<?= (int) $siparis['id'] ?>"
                                    name="yorum"
                                    rows="3"
                                    maxlength="500"
                                    placeholder="Lezzet, hız, paketleme… deneyimini yaz (opsiyonel)"
                                ></textarea>
                                <span class="order-review__composer-meta">
                                    <span>Paylaşmak istemezsen boş bırakabilirsin</span>
                                    <span class="order-review__counter" data-review-count>0/500</span>
                                </span>
                            </label>

                            <div class="order-review__foot">
                                <button class="btn btn-primary order-review__submit" type="submit">
                                    Değerlendirmeyi gönder
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                    <?php if ($kapali): ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if ($iletisimAcik): ?>
                        <div class="order-card__foot" data-order-contact-wrap>
                            <?php if ($iletisimKalan > 0): ?>
                                <span
                                    class="order-card__countdown"
                                    data-order-countdown
                                    data-until="<?= (int) $iletisimBitis ?>"
                                    aria-label="Restorana yazmak için kalan süre"
                                ><?= sprintf('%d:%02d', intdiv($iletisimKalan, 60), $iletisimKalan % 60) ?></span>
                            <?php endif; ?>
                            <button
                                type="button"
                                class="btn btn-outline btn-sm"
                                data-order-contact
                                data-order-id="<?= (int) $siparis['id'] ?>"
                                data-store="<?= e((string) $siparis['isletme_adi']) ?>"
                            >
                                Restoran ile iletişime geç
                            </button>
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php if ($iletisimGoster): ?>
    <?php $iletisimKonulari = siparis_iletisim_konulari(); ?>
    <div
        class="order-contact"
        id="orderContact"
        hidden
        data-url="<?= e(url('/pages/musteri/siparis_iletisim.php')) ?>"
        data-csrf="<?= e(csrf_token()) ?>"
    >
        <div class="order-contact__backdrop" data-order-contact-close></div>
        <div class="order-contact__dialog" role="dialog" aria-modal="true" aria-labelledby="orderContactTitle">
            <button type="button" class="order-contact__close" data-order-contact-close aria-label="Kapat">×</button>
            <p class="order-contact__kicker" id="orderContactStore"></p>
            <h2 id="orderContactTitle">Restoran ile iletişime geç</h2>

            <div data-order-contact-step="pick">
                <p class="order-contact__lead">Konunu seç. Bildiğimiz konularda ekibimiz sana dönüş yapar. Farklı bir durumsa seni restorana bağlarız.</p>
                <div class="order-contact__topics">
                    <?php foreach ($iletisimKonulari as $kod => $konu): ?>
                        <label class="order-contact__topic">
                            <input type="radio" name="order_contact_konu" value="<?= e($kod) ?>">
                            <span><?= e((string) $konu['label']) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <button type="button" class="btn btn-primary" id="orderContactNext" disabled>Devam</button>
            </div>

            <div data-order-contact-step="offline" hidden>
                <p class="order-contact__lead" id="orderContactOfflineLead"></p>
                <label class="order-contact__note" for="orderContactNote">
                    Notun
                    <textarea id="orderContactNote" rows="3" maxlength="400" placeholder="Kısaca ne olduğunu yaz (opsiyonel)"></textarea>
                </label>
                <div class="order-contact__actions">
                    <button type="button" class="btn btn-ghost btn-sm" data-order-contact-back>Geri</button>
                    <button type="button" class="btn btn-primary" id="orderContactSend">Talebi gönder</button>
                </div>
            </div>

            <div data-order-contact-step="done" hidden>
                <p class="order-contact__lead" id="orderContactDone"></p>
                <button type="button" class="btn btn-primary" data-order-contact-close>Tamam</button>
            </div>

            <div data-order-contact-step="call" hidden>
                <p class="order-contact__lead" id="orderContactCallLead"></p>
                <a class="btn btn-primary" id="orderContactCall" href="#">Restoranı ara</a>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>

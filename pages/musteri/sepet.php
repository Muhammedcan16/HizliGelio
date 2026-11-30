<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('musteri');

$user = current_user();
sepet_fiyatlari_yenile($pdo);
$cart = cart();
$cartIsletmeId = cart_isletme_id();
$isletme = null;

if ($cartIsletmeId) {
    $stmt = $pdo->prepare('SELECT * FROM isletmeler WHERE id = ? LIMIT 1');
    $stmt->execute([$cartIsletmeId]);
    $isletme = $stmt->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'guncelle') {
        $cartKey = (string) ($_POST['cart_key'] ?? '');
        $adet = (int) ($_POST['adet'] ?? 0);
        $isAjax = isset($_POST['ajax']) || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
        $ok = false;
        $lineTotal = 0.0;
        $unitPrice = 0.0;
        $newAdet = 0;

        if ($cartKey !== '' && isset($cart[$cartKey])) {
            if ($adet <= 0) {
                unset($cart[$cartKey]);
                $ok = true;
            } else {
                $stmt = $pdo->prepare('SELECT stok FROM urunler WHERE id = ?');
                $stmt->execute([(int) $cart[$cartKey]['urun_id']]);
                $stok = (int) ($stmt->fetchColumn() ?: 0);
                $newAdet = min($adet, max(1, $stok));
                $cart[$cartKey]['adet'] = $newAdet;
                $unitPrice = (float) $cart[$cartKey]['fiyat'];
                $lineTotal = $unitPrice * $newAdet;
                $ok = true;
            }
            $_SESSION['cart'] = $cart;
            if (!$cart) {
                cart_clear();
            }
            if (!$isAjax) {
                flash('success', 'Sepet güncellendi.');
            }
        }

        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            $ara = cart_total();
            $aktif = aktif_kupon();
            $indirim = 0.0;
            if ($aktif && $cart) {
                $yeniden = kupon_dogrula($pdo, (int) $user['id'], (string) $aktif['kod'], $ara, cart_isletme_id());
                if ($yeniden['ok']) {
                    $indirim = (float) $yeniden['indirim'];
                    $_SESSION['aktif_kupon']['indirim'] = $indirim;
                } else {
                    aktif_kupon_temizle();
                    $aktif = null;
                }
            }
            echo json_encode([
                'ok' => $ok,
                'removed' => $ok && $adet <= 0,
                'adet' => $newAdet,
                'unit_price' => $unitPrice,
                'line_total' => $lineTotal,
                'ara_toplam' => $ara,
                'liste_toplam' => sepet_liste_toplam(),
                'kampanya_indirim' => sepet_kampanya_indirimi(),
                'indirim' => $indirim,
                'odenecek' => max(0, $ara - $indirim),
                'cart_count' => cart_count(),
                'empty' => !cart(),
                'kupon_aktif' => (bool) $aktif,
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        redirect('/pages/musteri/sepet.php');
    }

    if ($action === 'sil') {
        $cartKey = (string) ($_POST['cart_key'] ?? '');
        if ($cartKey !== '') {
            unset($cart[$cartKey]);
            $_SESSION['cart'] = $cart;
            if (!$cart) {
                cart_clear();
            }
            flash('success', 'Ürün sepetten çıkarıldı.');
        }
        redirect('/pages/musteri/sepet.php');
    }

    if ($action === 'temizle') {
        cart_clear();
        flash('success', 'Sepet temizlendi.');
        redirect('/pages/musteri/sepet.php');
    }

    if ($action === 'kupon_uygula') {
        $kod = strtoupper(trim((string) ($_POST['kupon_kodu'] ?? '')));
        $ara = cart_total();
        $sonuc = kupon_dogrula($pdo, (int) $user['id'], $kod, $ara, $cartIsletmeId);
        if (!$sonuc['ok']) {
            $mesaj = !empty($sonuc['sart']) ? kupon_sart_mesaji() : (string) $sonuc['message'];
            $_SESSION['sepet_kupon_uyari'] = $mesaj;
            $_SESSION['sepet_kupon_kod'] = $kod;
            flash('error', $mesaj);
            redirect('/pages/musteri/sepet.php');
        }
        unset($_SESSION['sepet_kupon_uyari'], $_SESSION['sepet_kupon_kod']);
        $kupon = $sonuc['kupon'];
        $_SESSION['aktif_kupon'] = [
            'kod' => (string) $kupon['kod'],
            'etiket' => (string) $kupon['etiket'],
            'tip' => (string) $kupon['tip'],
            'deger' => (float) $kupon['deger'],
            'min_sepet' => (float) $kupon['min_sepet'],
            'isletme_ids' => $kupon['isletme_ids'],
            'indirim' => (float) $sonuc['indirim'],
            'kaynak' => (string) ($kupon['kaynak'] ?? 'musteri'),
            'isletme_kupon_id' => (int) ($kupon['isletme_kupon_id'] ?? 0),
        ];
        flash('success', 'Kupon uygulandı: -' . money((float) $sonuc['indirim']));
        redirect('/pages/musteri/sepet.php');
    }

    if ($action === 'kupon_kaldir') {
        aktif_kupon_temizle();
        flash('success', 'Kupon kaldırıldı.');
        redirect('/pages/musteri/sepet.php');
    }

    if ($action === 'temizle_ve_gec') {
        $switchTo = $_SESSION['cart_switch_to'] ?? null;
        cart_clear();
        if (is_array($switchTo) && !empty($switchTo['return_to'])) {
            flash('success', 'Sepet temizlendi. Artık «' . ($switchTo['isletme_adi'] ?? 'yeni işletme') . '» ürünlerini ekleyebilirsin.');
            redirect(safe_return_to((string) $switchTo['return_to'], '/pages/musteri/index.php'));
        }
        flash('success', 'Sepet temizlendi.');
        redirect('/pages/musteri/sepet.php');
    }
}

$pageTitle = 'Sepet';
$adresler = musteri_adresler($pdo, (int) $user['id']);
$kartlar = musteri_kartlar($pdo, (int) $user['id']);
$varsayilanAdresId = 0;
foreach ($adresler as $a) {
    if ((int) $a['varsayilan'] === 1) {
        $varsayilanAdresId = (int) $a['id'];
        break;
    }
}
if ($varsayilanAdresId === 0 && $adresler) {
    $varsayilanAdresId = (int) $adresler[0]['id'];
}
$iller = location_iller();
$cartLock = isset($_GET['cart_lock']);
$switchTo = $_SESSION['cart_switch_to'] ?? null;

$araToplam = cart_total();
$listeToplam = sepet_liste_toplam();
$kampanyaIndirim = sepet_kampanya_indirimi();
$aktifKupon = aktif_kupon();
$indirimTutari = 0.0;
if ($aktifKupon && $cart) {
    $yeniden = kupon_dogrula($pdo, (int) $user['id'], (string) $aktifKupon['kod'], $araToplam, $cartIsletmeId);
    if ($yeniden['ok']) {
        $indirimTutari = (float) $yeniden['indirim'];
        $_SESSION['aktif_kupon']['indirim'] = $indirimTutari;
        $aktifKupon = aktif_kupon();
    } else {
        aktif_kupon_temizle();
        $aktifKupon = null;
        if (!empty($yeniden['sart'])) {
            $_SESSION['sepet_kupon_uyari'] = kupon_sart_mesaji();
        }
    }
}
$kuponUyari = trim((string) ($_SESSION['sepet_kupon_uyari'] ?? ''));
$kuponKodDeneme = trim((string) ($_SESSION['sepet_kupon_kod'] ?? ''));
unset($_SESSION['sepet_kupon_uyari'], $_SESSION['sepet_kupon_kod']);
$odenecek = max(0, $araToplam - $indirimTutari);

$stokMap = [];
if ($cart) {
    $urunIds = array_values(array_unique(array_map(
        static fn(array $item): int => (int) $item['urun_id'],
        $cart
    )));
    if ($urunIds) {
        $placeholders = implode(',', array_fill(0, count($urunIds), '?'));
        $stokStmt = $pdo->prepare("SELECT id, stok FROM urunler WHERE id IN ($placeholders)");
        $stokStmt->execute($urunIds);
        foreach ($stokStmt->fetchAll() as $row) {
            $stokMap[(int) $row['id']] = (int) $row['stok'];
        }
    }
}

require __DIR__ . '/../../includes/header.php';
?>

<div class="section-head">
    <div>
        <h1>Sepetim</h1>
        <p class="muted">
            <?php if ($isletme): ?>
                Sipariş: <strong><?= e($isletme['isletme_adi']) ?></strong>
                <span class="cart-single-hint">· Aynı anda yalnızca bu işletmeden sipariş verebilirsin</span>
            <?php else: ?>
                Siparişini gözden geçir ve onayla.
            <?php endif; ?>
        </p>
    </div>
    <a class="btn btn-ghost" href="<?= e(url($isletme ? '/pages/musteri/isletme.php?id=' . (int) $isletme['id'] : '/pages/musteri/index.php')) ?>">
        <?= $isletme ? 'Menüye dön' : 'Alışverişe dön' ?>
    </a>
</div>

<?php if ($cart && $cartLock && is_array($switchTo)): ?>
    <div class="alert alert-info cart-lock-banner">
        <div>
            <strong>Başka işletmeye geçmek istiyorsun</strong>
            <p style="margin:0.35rem 0 0">
                Sepetinde <strong><?= e((string) ($isletme['isletme_adi'] ?? 'mevcut işletme')) ?></strong> ürünleri var.
                «<?= e((string) ($switchTo['isletme_adi'] ?? 'diğer işletme')) ?>» için ekleme yapılamaz.
                Önce bu siparişi tamamla ya da sepeti temizle.
            </p>
        </div>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="temizle_ve_gec">
            <button class="btn btn-secondary btn-sm" type="submit" data-confirm="Mevcut sepet silinsin ve diğer işletmeye geçilsin mi?">
                Sepeti temizle ve geç
            </button>
        </form>
    </div>
<?php elseif ($cart): ?>
    <div class="cart-rule-note">
        Aynı anda yalnızca <strong>1 işletmeden</strong> alışveriş yapabilirsin. Aynı restorandan birden fazla ürün ekleyebilirsin.
    </div>
<?php endif; ?>

<?php if (!$cart): ?>
    <div class="panel">
        <p class="muted">Sepetin boş. Bir işletmeden ürün ekleyebilirsin.</p>
    </div>
<?php else: ?>
    <div
        class="checkout"
        id="checkoutWizard"
        data-csrf="<?= e(csrf_token()) ?>"
        data-update-url="<?= e(url('/pages/musteri/sepet.php')) ?>"
    >
        <nav class="checkout-steps" aria-label="Sipariş adımları">
            <button type="button" class="checkout-steps__item is-active" data-step-tab="1">
                <span class="checkout-steps__num">1</span>
                <span>Sepet</span>
            </button>
            <button type="button" class="checkout-steps__item" data-step-tab="2" disabled>
                <span class="checkout-steps__num">2</span>
                <span>Teslimat</span>
            </button>
            <button type="button" class="checkout-steps__item" data-step-tab="3" disabled>
                <span class="checkout-steps__num">3</span>
                <span>Ödeme</span>
            </button>
        </nav>

        <div class="checkout-panel" data-checkout-step="1">
            <div class="cart-step">
                <div class="cart-list">
                    <?php foreach ($cart as $cartKey => $item): ?>
                        <?php
                        $urunId = (int) $item['urun_id'];
                        $maxStok = max(1, $stokMap[$urunId] ?? (int) $item['adet']);
                        $birim = (float) $item['fiyat'];
                        $listeBirim = (float) ($item['liste_fiyat'] ?? $birim);
                        $lineTotal = $birim * (int) $item['adet'];
                        ?>
                        <article
                            class="cart-line"
                            data-cart-key="<?= e((string) $cartKey) ?>"
                            data-unit-price="<?= e((string) $item['fiyat']) ?>"
                        >
                            <div class="cart-line__info">
                                <strong><?= e($item['ad']) ?></strong>
                                <?php if (!empty($item['secenek_ozet'])): ?>
                                    <small class="muted"><?= e($item['secenek_ozet']) ?></small>
                                <?php endif; ?>
                                <span class="cart-line__unit muted">
                                    <?php if ($listeBirim > $birim): ?>
                                        <span class="menu-item__price-old"><?= e(money($listeBirim)) ?></span>
                                    <?php endif; ?>
                                    <?= e(money($birim)) ?> / adet
                                </span>
                            </div>
                            <div class="cart-line__qty">
                                <div class="qty-stepper" data-cart-qty>
                                    <button type="button" class="qty-stepper__btn" data-qty="-1" aria-label="Azalt">−</button>
                                    <input
                                        type="number"
                                        value="<?= (int) $item['adet'] ?>"
                                        min="1"
                                        max="<?= $maxStok ?>"
                                        readonly
                                        aria-label="Adet"
                                    >
                                    <button type="button" class="qty-stepper__btn" data-qty="1" aria-label="Artır">+</button>
                                </div>
                            </div>
                            <div class="cart-line__total" data-line-total><?= e(money($lineTotal)) ?></div>
                            <form method="post" class="cart-line__remove">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="sil">
                                <input type="hidden" name="cart_key" value="<?= e((string) $cartKey) ?>">
                                <button class="btn btn-ghost btn-sm" type="submit" aria-label="Sil">Sil</button>
                            </form>
                        </article>
                    <?php endforeach; ?>
                </div>

                <aside class="panel cart-summary">
                    <div class="section-head" style="margin-top:0">
                        <h2>Özet</h2>
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="temizle">
                            <button class="btn btn-ghost btn-sm" type="submit">Sepeti temizle</button>
                        </form>
                    </div>

                    <div class="cart-totals">
                        <div class="cart-totals__row">
                            <span>Ara toplam</span>
                            <strong data-cart-ara><?= e(money($kampanyaIndirim > 0 ? $listeToplam : $araToplam)) ?></strong>
                        </div>
                        <?php if ($kampanyaIndirim > 0): ?>
                            <div class="cart-totals__row cart-totals__row--discount">
                                <span>Kampanya indirimi</span>
                                <strong data-cart-kampanya>-<?= e(money($kampanyaIndirim)) ?></strong>
                            </div>
                        <?php endif; ?>
                        <?php if ($aktifKupon): ?>
                            <div class="cart-totals__row cart-totals__row--discount" data-cart-indirim-row>
                                <span>İndirim (<?= e((string) $aktifKupon['kod']) ?>)</span>
                                <strong data-cart-indirim>-<?= e(money($indirimTutari)) ?></strong>
                            </div>
                        <?php endif; ?>
                        <div class="cart-totals__row cart-totals__row--grand">
                            <span>Ödenecek</span>
                            <strong data-cart-odenecek><?= e(money($odenecek)) ?></strong>
                        </div>
                    </div>

                    <div class="coupon-apply">
                        <h3 class="coupon-apply__title">İndirim kuponu</h3>
                        <?php if ($aktifKupon): ?>
                            <div class="coupon-apply__active">
                                <div>
                                    <strong><?= e((string) $aktifKupon['kod']) ?></strong>
                                    <small><?= e((string) $aktifKupon['etiket']) ?> · -<?= e(money($indirimTutari)) ?></small>
                                </div>
                                <form method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="kupon_kaldir">
                                    <button class="btn btn-ghost btn-sm" type="submit">Kaldır</button>
                                </form>
                            </div>
                        <?php else: ?>
                            <form method="post" class="coupon-apply__form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="kupon_uygula">
                                <label class="coupon-apply__field">
                                    <span class="coupon-apply__icon" aria-hidden="true">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M4 9V7a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v2M4 15v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><circle cx="9" cy="12" r="1.4" fill="currentColor"/><circle cx="15" cy="12" r="1.4" fill="currentColor"/><path d="M4 12h16" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-dasharray="2.5 3.5"/></svg>
                                    </span>
                                    <input
                                        type="text"
                                        name="kupon_kodu"
                                        maxlength="24"
                                        placeholder="Kupon kodu"
                                        autocomplete="off"
                                        spellcheck="false"
                                        required
                                        aria-label="Kupon kodu"
                                        value="<?= e($kuponKodDeneme) ?>"
                                        <?= $kuponUyari !== '' ? 'aria-invalid="true" aria-describedby="kuponUyari"' : '' ?>
                                    >
                                </label>
                                <button class="coupon-apply__btn" type="submit">Uygula</button>
                            </form>
                            <?php if ($kuponUyari !== ''): ?>
                                <p class="coupon-apply__alert" id="kuponUyari" role="alert"><?= e($kuponUyari) ?></p>
                            <?php else: ?>
                                <p class="coupon-apply__hint">Çarktan kazandığın kodu buraya yaz.</p>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>

                    <div class="checkout-nav">
                        <button type="button" class="btn btn-primary btn-block" data-step-next="2">Teslimat</button>
                    </div>
                </aside>
            </div>
        </div>

        <form
            method="post"
            action="<?= e(url('/pages/musteri/siparis_olustur.php')) ?>"
            id="siparisForm"
            data-lokasyon-api="<?= e(url('/api/lokasyon.php')) ?>"
        >
            <?= csrf_field() ?>

            <div class="checkout-panel panel checkout-panel--narrow" data-checkout-step="2" hidden>
                <h2 class="checkout-panel__title">Teslimat adresi</h2>
                <?php if ($adresler): ?>
                    <div class="checkout-choices" id="addressChoices">
                        <?php foreach ($adresler as $adres): ?>
                            <label class="checkout-choice">
                                <input
                                    type="radio"
                                    name="adres_modu"
                                    value="kayitli"
                                    data-adres-id="<?= (int) $adres['id'] ?>"
                                    <?= $varsayilanAdresId === (int) $adres['id'] ? 'checked' : '' ?>
                                >
                                <span class="checkout-choice__body">
                                    <strong><?= e($adres['takma_ad']) ?></strong>
                                    <?php if ((int) $adres['varsayilan'] === 1): ?>
                                        <span class="settings-badge">Varsayılan</span>
                                    <?php endif; ?>
                                    <small><?= e(format_adres($adres['il'], $adres['ilce'], $adres['mahalle'], $adres['adres_detay'])) ?></small>
                                </span>
                            </label>
                        <?php endforeach; ?>
                        <label class="checkout-choice">
                            <input type="radio" name="adres_modu" value="yeni" id="adresModuYeni">
                            <span class="checkout-choice__body">
                                <strong>Yeni adres kullan</strong>
                                <small>Bu sipariş için farklı bir adres gir</small>
                            </span>
                        </label>
                    </div>
                    <input type="hidden" name="adres_id" id="adresIdInput" value="<?= $varsayilanAdresId ?>">
                <?php else: ?>
                    <input type="hidden" name="adres_modu" value="yeni">
                    <p class="muted checkout-lead">Kayıtlı adresin yok. Teslimat adresini aşağıya yaz.</p>
                <?php endif; ?>

                <div id="yeniAdresBlock" class="checkout-new-address" <?= $adresler ? 'hidden' : '' ?>>
                    <div class="form-grid form-grid--3 loc-pickers checkout-new-address__locs">
                        <?php
                        render_location_picker('il', 'İl', 'İl seçin', $iller, '', false, !$adresler, 'checkout');
                        render_location_picker('ilce', 'İlçe', 'İlçe seçin', [], '', true, !$adresler, 'checkout');
                        render_location_picker('mahalle', 'Mahalle', 'Mahalle seçin', [], '', true, !$adresler, 'checkout');
                        ?>
                    </div>
                    <div class="form-group checkout-field">
                        <label for="adres_detay">Adres detayı</label>
                        <textarea id="adres_detay" name="adres_detay" rows="3" <?= $adresler ? '' : 'required' ?> placeholder="Cadde, sokak, bina no, daire no..."></textarea>
                    </div>
                    <label class="checkout-save-check">
                        <input type="checkbox" name="adres_kaydet" id="adresKaydetCheck" value="1">
                        <span>Bu adresi kaydet</span>
                    </label>
                    <div class="form-group checkout-field" id="adresTakmaWrap" hidden>
                        <label for="adres_takma_checkout">Takma ad</label>
                        <input type="text" id="adres_takma_checkout" name="takma_ad" maxlength="80" placeholder="Ev, İş, Annem…">
                    </div>
                </div>

                <div class="checkout-nav">
                    <button type="button" class="btn btn-ghost" data-step-prev="1">Geri</button>
                    <button type="button" class="btn btn-primary" data-step-next="3">Ödemeye geç</button>
                </div>
            </div>

            <div class="checkout-panel panel checkout-panel--pay" data-checkout-step="3" hidden>
                <h2 class="checkout-panel__title">Ödeme</h2>

                <div class="pay-methods" role="radiogroup" aria-label="Ödeme yöntemi">
                    <label class="pay-method">
                        <input type="radio" name="odeme_yontemi" value="nakit" checked>
                        <span class="pay-method__body">
                            <strong>Nakit</strong>
                            <small>Kapıda nakit ödeme</small>
                        </span>
                    </label>
                    <label class="pay-method">
                        <input type="radio" name="odeme_yontemi" value="kapida_pos">
                        <span class="pay-method__body">
                            <strong>Kapıda POS</strong>
                            <small>Teslimatta kartla öde</small>
                        </span>
                    </label>
                    <label class="pay-method">
                        <input type="radio" name="odeme_yontemi" value="kredi_karti" id="odemeYontemiKart">
                        <span class="pay-method__body">
                            <strong>Kredi Kartı</strong>
                            <small>Online kart ile öde</small>
                        </span>
                    </label>
                </div>

                <div id="krediKartSection" class="kredi-kart-section" hidden>
                    <?php if ($kartlar): ?>
                        <div class="checkout-choices" id="cardChoices">
                            <?php foreach ($kartlar as $i => $kart): ?>
                                <label class="checkout-choice">
                                    <input
                                        type="radio"
                                        name="odeme_modu"
                                        value="kayitli"
                                        data-kart-id="<?= (int) $kart['id'] ?>"
                                        <?= $i === 0 ? 'checked' : '' ?>
                                    >
                                    <span class="checkout-choice__body">
                                        <strong><?= e($kart['takma_ad']) ?></strong>
                                        <span class="settings-badge settings-badge--card"><?= e(card_brand_label((string) $kart['marka'])) ?></span>
                                        <small>•••• <?= e($kart['son4']) ?> · <?= sprintf('%02d', (int) $kart['son_kullanma_ay']) ?>/<?= e(substr((string) $kart['son_kullanma_yil'], -2)) ?></small>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                            <label class="checkout-choice">
                                <input type="radio" name="odeme_modu" value="yeni" id="odemeModuYeni">
                                <span class="checkout-choice__body">
                                    <strong>Yeni kart ile öde</strong>
                                    <small>Kart bilgilerini gir</small>
                                </span>
                            </label>
                        </div>
                        <input type="hidden" name="kart_id" id="kartIdInput" value="<?= (int) $kartlar[0]['id'] ?>">
                    <?php else: ?>
                        <input type="hidden" name="odeme_modu" value="yeni" id="odemeModuHidden">
                    <?php endif; ?>

                    <div id="yeniKartBlock" class="pay-layout" <?= $kartlar ? 'hidden' : '' ?>>
                        <div class="pay-form-panel">
                            <div class="pay-form">
                                <div class="form-group checkout-field">
                                    <label for="kart_sahibi">Kart üzerindeki isim</label>
                                    <input type="text" id="kart_sahibi" name="kart_sahibi" autocomplete="cc-name" placeholder="AD SOYAD">
                                </div>
                                <div class="form-group checkout-field">
                                    <label for="kart_no">Kart numarası</label>
                                    <input type="text" id="kart_no" name="kart_no" inputmode="numeric" autocomplete="cc-number" maxlength="19" placeholder="•••• •••• •••• ••••">
                                </div>
                                <div class="pay-form__row pay-form__row--skt">
                                    <div class="form-group checkout-field">
                                        <label for="kart_skt">Son kullanma</label>
                                        <input type="text" id="kart_skt" name="kart_skt" inputmode="numeric" autocomplete="cc-exp" maxlength="5" placeholder="AA/YY" aria-describedby="kart_skt_hint">
                                        <small id="kart_skt_hint" class="field-hint">Örn. 12/27</small>
                                    </div>
                                    <div class="form-group checkout-field">
                                        <label for="kart_cvv">CVV</label>
                                        <input type="password" id="kart_cvv" name="kart_cvv" inputmode="numeric" maxlength="3" autocomplete="cc-csc" placeholder="•••">
                                    </div>
                                </div>
                                <label class="checkout-save-check">
                                    <input type="checkbox" name="kart_kaydet" id="kartKaydetCheck" value="1">
                                    <span>Bu kartı kaydet</span>
                                </label>
                                <div class="form-group checkout-field" id="kartTakmaWrap" hidden>
                                    <label for="kart_takma">Takma ad</label>
                                    <input type="text" id="kart_takma" name="kart_takma_ad" maxlength="80" placeholder="Kişisel kart, İş kartı…">
                                </div>
                            </div>
                        </div>

                        <aside class="pay-preview" aria-hidden="true">
                            <div class="cc-card" id="ccPreview">
                                <div class="cc-card__top">
                                    <span class="cc-card__chip" aria-hidden="true"></span>
                                    <span class="cc-card__brand" data-cc-brand>KART</span>
                                </div>
                                <p class="cc-card__number" data-cc-number>•••• •••• •••• ••••</p>
                                <div class="cc-card__bottom">
                                    <div class="cc-card__holder">
                                        <span class="cc-card__label">Kart sahibi</span>
                                        <strong class="cc-card__value" data-cc-name>AD SOYAD</strong>
                                    </div>
                                    <div class="cc-card__meta">
                                        <span class="cc-card__label">SKT</span>
                                        <strong class="cc-card__value" data-cc-exp>AA/YY</strong>
                                    </div>
                                    <div class="cc-card__meta">
                                        <span class="cc-card__label">CVV</span>
                                        <strong class="cc-card__value" data-cc-cvv>•••</strong>
                                    </div>
                                </div>
                            </div>
                        </aside>
                    </div>
                </div>

                <div class="form-group checkout-field checkout-note">
                    <label for="notlar">Sipariş notu (opsiyonel)</label>
                    <textarea id="notlar" name="notlar" rows="2" placeholder="Kapıda zili çalmayın, sos ayrı gelsin…"></textarea>
                </div>

                <div class="checkout-nav checkout-nav--pay">
                    <button type="button" class="btn btn-ghost" data-step-prev="2">Geri</button>
                    <button class="btn btn-primary" type="submit">
                        Siparişi onayla · <span data-cart-odenecek><?= e(money($odenecek)) ?></span>
                    </button>
                </div>
            </div>
        </form>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>

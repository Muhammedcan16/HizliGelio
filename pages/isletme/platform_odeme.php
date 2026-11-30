<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('isletme');

$isletmeId = current_isletme_id($pdo);
if (!$isletmeId) {
    flash('error', 'İşletme bilgilerini tamamlamalısın.');
    redirect('/pages/auth/isletme_kayit.php?tamamla=1');
}

$isletmeOranStmt = $pdo->prepare(
    'SELECT komisyon_orani, odeme_kesinti_orani, kurye_ucreti FROM isletmeler WHERE id = ? LIMIT 1'
);
$isletmeOranStmt->execute([$isletmeId]);
$isletmeOran = $isletmeOranStmt->fetch() ?: [];

$komisyonOran = (float) ($isletmeOran['komisyon_orani'] ?? app_config('muhasebe.komisyon_orani', 0.10));
$odemeOran = (float) ($isletmeOran['odeme_kesinti_orani'] ?? app_config('muhasebe.odeme_kesinti_orani', 0.025));
$kuryeUcret = (float) ($isletmeOran['kurye_ucreti'] ?? app_config('muhasebe.kurye_ucreti', 29.90));

$odemeYontemleri = [
    'havale_eft' => 'Havale / EFT',
    'kredi_karti' => 'Kredi kartı',
];

$borc = isletme_platform_borc($pdo, $isletmeId, $komisyonOran, $odemeOran, $kuryeUcret);
$kalanBorc = (float) $borc['kalan'];
$toplamBorcKesinti = (float) $borc['kesinti'];
$toplamOdenen = (float) $borc['odenen'];
$bekleyenOdeme = (float) $borc['bekleyen'];
$tumOzet = $borc['ozet'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'borc_ode') {
        $yontem = (string) ($_POST['yontem'] ?? '');
        $tutarIn = trim((string) ($_POST['tutar'] ?? ''));
        if (preg_match('/^\d{1,3}(\.\d{3})*,\d{1,2}$/', $tutarIn)) {
            $tutar = round((float) str_replace(['.', ','], ['', '.'], $tutarIn), 2);
        } else {
            $tutar = round((float) str_replace(',', '.', $tutarIn), 2);
        }
        $referans = trim((string) ($_POST['referans'] ?? ''));
        $notlar = trim((string) ($_POST['notlar'] ?? ''));

        if (!isset($odemeYontemleri[$yontem])) {
            flash('error', 'Geçerli bir ödeme yöntemi seç.');
        } elseif ($kalanBorc <= 0) {
            flash('info', 'Ödenecek borç bulunmuyor.');
        } elseif ($tutar < 1) {
            flash('error', 'Ödeme tutarı en az 1,00 ₺ olmalı.');
        } elseif ($tutar > $kalanBorc + 0.001) {
            flash('error', 'Tutar kalan borçtan (' . money($kalanBorc) . ') fazla olamaz.');
        } elseif ($yontem === 'havale_eft' && $referans === '') {
            flash('error', 'Havale / EFT için dekont veya referans no zorunlu.');
        } elseif ($yontem === 'kredi_karti') {
            $kartNo = (string) ($_POST['kart_no'] ?? '');
            $kartSahibi = trim((string) ($_POST['kart_sahibi'] ?? ''));
            $kartSkt = trim((string) ($_POST['kart_skt'] ?? ''));
            $kartCvv = (string) ($_POST['kart_cvv'] ?? '');
            [$kartAy, $kartYil] = parse_card_expiry($kartSkt);
            $kartHata = validate_card_input($kartNo, $kartSahibi, $kartAy, $kartYil, $kartCvv);
            if ($kartHata !== null) {
                flash('error', $kartHata);
                redirect('/pages/isletme/platform_odeme.php');
            }
            $digits = normalize_card_number($kartNo);
            $son4 = substr($digits, -4);
            $pdo->prepare(
                'INSERT INTO isletme_borc_odemeleri (isletme_id, tutar, yontem, referans, notlar, durum)
                 VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([
                $isletmeId,
                $tutar,
                $yontem,
                '•••• ' . $son4,
                $notlar !== '' ? $notlar : null,
                'onaylandi',
            ]);
            flash('success', money($tutar) . ' kart ile ödendi. Borç bakiyen güncellendi.');
        } else {
            $pdo->prepare(
                'INSERT INTO isletme_borc_odemeleri (isletme_id, tutar, yontem, referans, notlar, durum)
                 VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([
                $isletmeId,
                $tutar,
                $yontem,
                $referans !== '' ? $referans : null,
                $notlar !== '' ? $notlar : null,
                'beklemede',
            ]);
            flash('success', money($tutar) . ' havale bildirimi alındı. Onaylanınca borç bakiyenden düşülecek.');
        }
        redirect('/pages/isletme/platform_odeme.php');
    }

    flash('error', 'Geçersiz işlem.');
    redirect('/pages/isletme/platform_odeme.php');
}

$odemeGecmisStmt = $pdo->prepare(
    'SELECT * FROM isletme_borc_odemeleri WHERE isletme_id = ? ORDER BY created_at DESC, id DESC LIMIT 20'
);
$odemeGecmisStmt->execute([$isletmeId]);
$odemeGecmisi = $odemeGecmisStmt->fetchAll();

$iban = (string) app_config('muhasebe.odeme_iban', '');
$alici = (string) app_config('muhasebe.odeme_alici', 'HızlıGelio');
$banka = (string) app_config('muhasebe.odeme_banka', '');
$aciklamaOrnek = str_replace(
    '{ISLETME_ID}',
    (string) $isletmeId,
    (string) app_config('muhasebe.odeme_aciklama_ornek', 'HG-{ISLETME_ID} borç ödemesi')
);

$pageTitle = 'Platform ödeme';
$isletmeNav = 'platform_odeme';
require __DIR__ . '/../../includes/isletme_header.php';
?>

<p class="crm-lead">
    Nakit / kapıda POS siparişlerinde platform payını (komisyon<?= ((float) ($tumOzet['kurye'] ?? 0)) > 0 ? ' + KuryeGO' : '' ?>) buradan öde.
    Online kredi kartında kesintiler kaynakta düşülür; kalan tutarı yönetim sana aktarır.
    Platform ödemeleri en geç <strong>cumartesi</strong> yapılmalıdır.
</p>

<section class="crm-debt panel crm-panel" id="borcOdeme">
    <div class="crm-debt__head">
        <div>
            <h2 class="crm-panel__title" style="margin:0">Platform borcu</h2>
            <p class="muted" style="margin:0.35rem 0 0">
                Nakit / kapıda POS · komisyon<?= ((float) $tumOzet['kurye']) > 0 ? ' + KuryeGO' : '' ?> − onaylı ödemeler
            </p>
        </div>
        <div class="crm-debt__balance<?= $kalanBorc > 0 ? ' is-due' : ' is-clear' ?>">
            <small>Kalan borç</small>
            <strong><?= e(money($kalanBorc)) ?></strong>
        </div>
    </div>

    <div class="crm-debt__breakdown">
        <div>
            <span>Toplam kesinti</span>
            <strong><?= e(money($toplamBorcKesinti)) ?></strong>
            <small>
                Komisyon <?= e(money((float) $tumOzet['komisyon'])) ?>
                · Ödeme <?= e(money((float) $tumOzet['odeme'])) ?>
                · Kurye <?= e(money((float) $tumOzet['kurye'])) ?>
            </small>
        </div>
        <div>
            <span>Onaylı ödemeler</span>
            <strong class="crm-debt__paid">−<?= e(money($toplamOdenen)) ?></strong>
        </div>
        <?php if ($bekleyenOdeme > 0): ?>
            <div>
                <span>Onay bekleyen</span>
                <strong><?= e(money($bekleyenOdeme)) ?></strong>
                <small>Havale bildirimi — onaylanınca düşülür</small>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($kalanBorc > 0): ?>
        <form method="post" class="crm-debt-pay" id="platformOdemeForm" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="borc_ode">

            <fieldset class="crm-debt-pay__methods">
                <legend>Ödeme yöntemi</legend>
                <label class="crm-debt-pay__method">
                    <input type="radio" name="yontem" value="havale_eft" checked data-debt-method>
                    <span>
                        <strong>Havale / EFT</strong>
                        <small>Dekont referansı ile bildir · onay sonrası borç düşer</small>
                    </span>
                </label>
                <label class="crm-debt-pay__method">
                    <input type="radio" name="yontem" value="kredi_karti" data-debt-method>
                    <span>
                        <strong>Kredi kartı</strong>
                        <small>Kart bilgileri ile anında öde · borç tutarı kadar düşülür</small>
                    </span>
                </label>
            </fieldset>

            <div class="crm-debt-pay__havale" data-debt-havale>
                <div class="crm-debt-pay__iban">
                    <div>
                        <span>Alıcı</span>
                        <strong><?= e($alici) ?></strong>
                    </div>
                    <?php if ($banka !== ''): ?>
                        <div>
                            <span>Banka</span>
                            <strong><?= e($banka) ?></strong>
                        </div>
                    <?php endif; ?>
                    <div>
                        <span>IBAN</span>
                        <strong class="crm-debt-pay__iban-no"><?= e($iban) ?></strong>
                    </div>
                    <div>
                        <span>Açıklama</span>
                        <strong><?= e($aciklamaOrnek) ?></strong>
                    </div>
                </div>
            </div>

            <div class="crm-debt-pay__card" data-debt-card hidden>
                <div class="pay-layout pay-layout--debt">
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
                                    <input type="text" id="kart_skt" name="kart_skt" inputmode="numeric" autocomplete="cc-exp" maxlength="5" placeholder="AA/YY">
                                    <small class="field-hint">Örn. 12/27</small>
                                </div>
                                <div class="form-group checkout-field">
                                    <label for="kart_cvv">CVV</label>
                                    <input type="password" id="kart_cvv" name="kart_cvv" inputmode="numeric" maxlength="3" autocomplete="cc-csc" placeholder="•••">
                                </div>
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

            <div class="crm-debt-pay__fields">
                <label class="crm-field">
                    <span>Ödenecek tutar (₺)</span>
                    <input
                        class="crm-input"
                        type="number"
                        name="tutar"
                        step="0.01"
                        min="1"
                        max="<?= e(number_format($kalanBorc, 2, '.', '')) ?>"
                        value="<?= e(number_format($kalanBorc, 2, '.', '')) ?>"
                        required
                    >
                </label>
                <label class="crm-field" data-debt-ref-wrap>
                    <span>Dekont / referans no</span>
                    <input class="crm-input" type="text" name="referans" maxlength="120" placeholder="Banka referans veya dekont no" data-debt-ref>
                </label>
                <label class="crm-field crm-field--full">
                    <span>Not (opsiyonel)</span>
                    <input class="crm-input" type="text" name="notlar" maxlength="255" placeholder="Ek açıklama">
                </label>
            </div>

            <div class="crm-debt-pay__actions">
                <button class="btn btn-primary" type="submit">
                    Ödemeyi tamamla · <?= e(money($kalanBorc)) ?>
                </button>
                <p class="muted crm-debt-pay__hint">
                    Ödediğin tutar kadar kalan borç temizlenir. Kısmi ödeme yapabilirsin.
                </p>
            </div>
        </form>
    <?php else: ?>
        <p class="crm-debt__ok">Borcun yok — platform kesintileri ödenmiş durumda.</p>
    <?php endif; ?>

    <?php if ($odemeGecmisi): ?>
        <div class="crm-debt-history">
            <h3>Ödeme geçmişi</h3>
            <ul>
                <?php foreach ($odemeGecmisi as $od): ?>
                    <?php
                    $y = (string) $od['yontem'];
                    $yLabel = $odemeYontemleri[$y] ?? $y;
                    $d = (string) $od['durum'];
                    $dLabel = match ($d) {
                        'onaylandi' => 'Onaylandı',
                        'beklemede' => 'Onay bekliyor',
                        'reddedildi' => 'Reddedildi',
                        default => $d,
                    };
                    ?>
                    <li>
                        <div>
                            <strong><?= e(money((float) $od['tutar'])) ?></strong>
                            <small>
                                <?= e($yLabel) ?>
                                · <?= e(date('d.m.Y H:i', strtotime((string) $od['created_at']))) ?>
                                <?php if (!empty($od['referans'])): ?>
                                    · <?= e((string) $od['referans']) ?>
                                <?php endif; ?>
                            </small>
                        </div>
                        <span class="badge badge-<?= $d === 'onaylandi' ? 'teslim' : ($d === 'beklemede' ? 'beklemede' : 'iptal') ?>">
                            <?= e($dLabel) ?>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
</section>

<p class="crm-fee-note">
    <a href="<?= e(url('/pages/isletme/muhasebe.php')) ?>">← Muhasebe özetine dön</a>
    · Platform kurye <?= e(money($kuryeUcret)) ?>/sipariş ·
    Ödeme %<?= e(rtrim(rtrim(number_format($odemeOran * 100, 2, ',', ''), '0'), ',')) ?> (yalnızca online kart) ·
    Komisyon %<?= e(rtrim(rtrim(number_format($komisyonOran * 100, 2, ',', ''), '0'), ',')) ?>
</p>

<?php require __DIR__ . '/../../includes/isletme_footer.php'; ?>

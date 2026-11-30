<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

if (is_logged_in()) {
    redirect(safe_return_to($_GET['return_to'] ?? null));
}

$error = '';
$returnTo = safe_return_to($_POST['return_to'] ?? $_GET['return_to'] ?? null);

$posted = [
    'ad' => '',
    'email' => '',
    'telefon' => '',
    'il' => '',
    'ilce' => '',
    'mahalle' => '',
    'adres' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    ensure_kullanici_telefon_unique($pdo);

    $posted['ad'] = trim((string) ($_POST['ad'] ?? ''));
    $posted['email'] = strtolower(trim((string) ($_POST['email'] ?? '')));
    $posted['telefon'] = normalize_phone((string) ($_POST['telefon'] ?? ''));
    $posted['il'] = trim((string) ($_POST['il'] ?? ''));
    $posted['ilce'] = trim((string) ($_POST['ilce'] ?? ''));
    $posted['mahalle'] = trim((string) ($_POST['mahalle'] ?? ''));
    $posted['adres'] = trim((string) ($_POST['adres'] ?? ''));
    $sifre = (string) ($_POST['sifre'] ?? '');
    $sifre2 = (string) ($_POST['sifre2'] ?? '');
    $returnTo = safe_return_to($_POST['return_to'] ?? null);
    $fromModal = !empty($_POST['from_modal']);

    if ($posted['ad'] === '' || $sifre === '') {
        $error = 'İsim soyisim ve şifre zorunludur.';
    } elseif ($posted['email'] === '' || !str_contains($posted['email'], '@')) {
        $error = 'E-posta adresinde @ işareti olmalı.';
    } elseif (!is_valid_email_address($posted['email'])) {
        $error = 'Geçerli bir e-posta adresi gir (ornek@mail.com).';
    } elseif (strlen($posted['telefon']) !== 11) {
        $error = 'Telefon 11 rakam olmalı (05xxxxxxxxx).';
    } elseif (!is_valid_tr_phone($posted['telefon'])) {
        $error = 'Telefon 05 ile başlamalı ve 11 rakam olmalı.';
    } elseif (!$fromModal && ($posted['il'] === '' || $posted['ilce'] === '' || $posted['mahalle'] === '')) {
        $error = 'İl, ilçe ve mahalle seçimi zorunludur.';
    } elseif (($posted['il'] !== '' || $posted['ilce'] !== '' || $posted['mahalle'] !== '')
        && ($posted['il'] === '' || $posted['ilce'] === '' || $posted['mahalle'] === '')) {
        $error = 'Adres için il, ilçe ve mahalle birlikte seçilmeli.';
    } elseif ($posted['il'] !== '' && !location_valid($posted['il'], $posted['ilce'], $posted['mahalle'])) {
        $error = 'Seçilen il / ilçe / mahalle geçersiz.';
    } elseif (strlen($sifre) < 6) {
        $error = 'Şifre en az 6 karakter olmalı.';
    } elseif ($sifre !== $sifre2) {
        $error = 'Şifreler eşleşmiyor.';
    } else {
        $checkMail = $pdo->prepare('SELECT id FROM kullanicilar WHERE LOWER(email) = ? LIMIT 1');
        $checkMail->execute([$posted['email']]);
        $checkTel = $pdo->prepare('SELECT id FROM kullanicilar WHERE telefon = ? LIMIT 1');
        $checkTel->execute([$posted['telefon']]);
        if ($checkMail->fetch()) {
            $error = 'Bu e-posta başka bir hesapta kayıtlı.';
        } elseif ($checkTel->fetch()) {
            $error = 'Bu telefon başka bir hesapta kayıtlı.';
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO kullanicilar (ad, email, telefon, sifre, rol, adres, il, ilce, mahalle)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $posted['ad'],
                $posted['email'],
                $posted['telefon'] !== '' ? $posted['telefon'] : null,
                password_hash($sifre, PASSWORD_DEFAULT),
                'musteri',
                $posted['adres'] !== '' ? $posted['adres'] : null,
                $posted['il'] !== '' ? $posted['il'] : null,
                $posted['ilce'] !== '' ? $posted['ilce'] : null,
                $posted['mahalle'] !== '' ? $posted['mahalle'] : null,
            ]);

            $id = (int) $pdo->lastInsertId();
            if ($posted['il'] !== '' && $posted['ilce'] !== '' && $posted['mahalle'] !== '') {
                $adresIns = $pdo->prepare(
                    'INSERT INTO musteri_adresler (musteri_id, takma_ad, il, ilce, mahalle, adres_detay, varsayilan)
                     VALUES (?, ?, ?, ?, ?, ?, 1)'
                );
                $adresIns->execute([
                    $id,
                    'Ev',
                    $posted['il'],
                    $posted['ilce'],
                    $posted['mahalle'],
                    $posted['adres'] !== '' ? $posted['adres'] : '',
                ]);
            }

            if (!otp_is_enabled()) {
                login_user([
                    'id' => $id,
                    'ad' => $posted['ad'],
                    'email' => $posted['email'],
                    'rol' => 'musteri',
                    'telefon' => $posted['telefon'],
                    'adres' => $posted['adres'],
                    'il' => $posted['il'],
                    'ilce' => $posted['ilce'],
                    'mahalle' => $posted['mahalle'],
                ]);
                flash('success', 'Hesabın oluşturuldu. Alışverişe başlayabilirsin.');
                redirect($returnTo);
            }

            $otp = otp_create_and_send($pdo, 'email', $posted['email'], 'kayit', $id, ['return_to' => $returnTo]);
            if (!$otp['ok']) {
                $error = 'Hesap oluştu ama kod gönderilemedi: ' . $otp['message'];
            } else {
                $_SESSION['otp_auth_user'] = $id;
                if ($fromModal) {
                    flash('success', $otp['message']);
                    $sep = str_contains($returnTo, '?') ? '&' : '?';
                    redirect($returnTo . $sep . 'auth=verify');
                }
                flash('success', $otp['message']);
                redirect('/pages/auth/otp_dogrula.php?return_to=' . rawurlencode($returnTo));
            }
        }
    }

    if ($error !== '' && $fromModal) {
        flash('error', $error);
        $sep = str_contains($returnTo, '?') ? '&' : '?';
        redirect($returnTo . $sep . 'auth=register');
    }
}

$iller = location_iller();
$ilceler = $posted['il'] !== '' ? location_ilceler($posted['il']) : [];
$mahalleler = ($posted['il'] !== '' && $posted['ilce'] !== '')
    ? location_mahalleler($posted['il'], $posted['ilce'])
    : [];

$pageTitle = 'Kayıt ol';
$bodyClass = 'page-auth';
require __DIR__ . '/../../includes/header.php';
?>

<div class="auth-card auth-card--wide">
    <div class="auth-card__intro">
        <h1>Müşteri kaydı</h1>
        <p class="muted">Sipariş vermek için hesap oluştur.</p>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" class="auth-form" id="kayitForm" data-account-validate="register" data-lokasyon-api="<?= e(url('/api/lokasyon.php')) ?>" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">

        <div class="form-grid form-grid--3">
            <div class="form-group">
                <label for="ad">Ad soyad</label>
                <input type="text" id="ad" name="ad" required autocomplete="name" value="<?= e($posted['ad']) ?>">
            </div>
            <div class="form-group">
                <label for="email">E-posta</label>
                <input type="email" id="email" name="email" required autocomplete="email" inputmode="email" placeholder="ornek@mail.com" value="<?= e($posted['email']) ?>">
                <p class="auth-field__error" data-field-error hidden></p>
            </div>
            <div class="form-group">
                <label for="telefon">Telefon</label>
                <input type="tel" id="telefon" name="telefon" required autocomplete="tel" inputmode="numeric" placeholder="05xxxxxxxxx" maxlength="11" pattern="05[0-9]{9}" title="11 rakam, 05 ile başlamalı" value="<?= e($posted['telefon']) ?>">
                <p class="auth-field__error" data-field-error hidden></p>
            </div>
        </div>

        <div class="form-grid form-grid--3 loc-pickers">
            <?php
            render_location_picker('il', 'İl', 'İl seçin', $iller, $posted['il'], false, true);
            render_location_picker('ilce', 'İlçe', 'İlçe seçin', $ilceler, $posted['ilce'], $posted['il'] === '', true);
            render_location_picker('mahalle', 'Mahalle', 'Mahalle seçin', $mahalleler, $posted['mahalle'], $posted['ilce'] === '', true);
            ?>
        </div>

        <div class="form-group form-group--full">
            <label for="adres">Adres detayı</label>
            <textarea id="adres" name="adres" rows="3" placeholder="Cadde, sokak, bina no, daire no..."><?= e($posted['adres']) ?></textarea>
        </div>

        <div class="form-grid form-grid--2">
            <div class="form-group">
                <label for="sifre">Şifre</label>
                <input type="password" id="sifre" name="sifre" required autocomplete="new-password">
            </div>
            <div class="form-group">
                <label for="sifre2">Şifre tekrar</label>
                <input type="password" id="sifre2" name="sifre2" required autocomplete="new-password">
            </div>
        </div>

        <div class="auth-form__actions">
            <button class="btn btn-primary" type="submit">Kayıt ol</button>
            <p class="muted auth-form__login">
                Zaten hesabın var mı?
                <a href="<?= e(url('/pages/auth/giris.php?return_to=' . rawurlencode($returnTo))) ?>"><strong>Giriş yap</strong></a>
            </p>
        </div>
    </form>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>

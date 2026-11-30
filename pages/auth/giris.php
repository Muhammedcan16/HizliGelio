<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

if (is_logged_in()) {
    $user = current_user();
    if (($user['rol'] ?? '') === 'yonetici' && yonetim_site_onizlemesi()) {
        flash('error', 'Önizlemede müşteri girişi yönetim oturumunu kapatır. Siteyi gezmeye devam edebilirsin.');
        redirect('/pages/musteri/index.php');
    }
    redirect(role_home((string) ($user['rol'] ?? 'musteri')));
}

$error = '';
$returnTo = safe_return_to($_POST['return_to'] ?? $_GET['return_to'] ?? null);
$fromModal = !empty($_POST['from_modal']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    ensure_kullanici_telefon_unique($pdo);
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $telefon = normalize_phone((string) ($_POST['telefon'] ?? ''));
    $sifre = (string) ($_POST['sifre'] ?? '');
    $returnTo = safe_return_to($_POST['return_to'] ?? null);

    if ($email === '' || !str_contains($email, '@')) {
        $error = 'E-posta adresinde @ işareti olmalı.';
    } elseif (!is_valid_email_address($email)) {
        $error = 'Geçerli bir e-posta adresi gir (ornek@mail.com).';
    } elseif (strlen($telefon) !== 11) {
        $error = 'Telefon 11 rakam olmalı (05xxxxxxxxx).';
    } elseif (!is_valid_tr_phone($telefon)) {
        $error = 'Telefon 05 ile başlamalı ve 11 rakam olmalı.';
    }

    if ($error === '') {
        $stmt = $pdo->prepare(
            'SELECT * FROM kullanicilar WHERE LOWER(email) = ? AND telefon = ? LIMIT 1'
        );
        $stmt->execute([$email, $telefon]);
        $user = $stmt->fetch();

        if ($user && password_verify($sifre, $user['sifre'])) {
            $rol = (string) ($user['rol'] ?? 'musteri');
            if ($rol === 'musteri' && musteri_hesabi_askida($pdo, (int) $user['id'])) {
                $error = 'Bu hesap askıya alınmış. Giriş yapılamaz.';
                if ($fromModal) {
                    flash('error', $error);
                    $sep = str_contains($returnTo, '?') ? '&' : '?';
                    redirect($returnTo . $sep . 'auth=login');
                }
            } else

            // Yönetici yalnızca kendi panelinden girer
            if ($rol === 'yonetici') {
                $error = 'Yönetici hesabıyla buradan giriş yapılamaz.';
                if ($fromModal) {
                    flash('error', $error);
                    $sep = str_contains($returnTo, '?') ? '&' : '?';
                    redirect($returnTo . $sep . 'auth=login');
                }
            } elseif (!otp_is_enabled()) {
                login_user($user);
                if ($rol === 'musteri') {
                    sync_musteri_varsayilan_adres($pdo, (int) $user['id']);
                    flash('success', 'Hoş geldiniz, ' . $user['ad'] . '!');
                    redirect($returnTo);
                }

                // İşletme: profil yoksa tamamlamaya gönder
                $biz = $pdo->prepare('SELECT id FROM isletmeler WHERE kullanici_id = ? LIMIT 1');
                $biz->execute([(int) $user['id']]);
                if (!$biz->fetch()) {
                    flash('success', 'Hoş geldiniz. İşletme bilgilerini tamamla.');
                    redirect('/pages/auth/isletme_kayit.php?tamamla=1');
                }
                flash('success', 'Hoş geldiniz, ' . $user['ad'] . '!');
                redirect('/pages/isletme/index.php');
            } else {
                $hedef = strtolower((string) $user['email']);
                if (!is_valid_email_address($hedef) || str_contains($hedef, '@phone.hizligelio.local')) {
                    $error = 'Bu hesapta doğrulanabilir e-posta yok. Ayarlardan e-postanı güncelle.';
                } else {
                    $otp = otp_create_and_send(
                        $pdo,
                        'email',
                        $hedef,
                        'giris',
                        (int) $user['id'],
                        ['return_to' => $returnTo, 'rol' => $rol]
                    );

                    if (!$otp['ok']) {
                        $error = $otp['message'];
                    } else {
                        $_SESSION['otp_auth_user'] = (int) $user['id'];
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
        } else {
            $error = 'E-posta, telefon ve şifre eşleşmiyor.';
        }
    }

    if ($fromModal && $error !== '') {
        flash('error', $error);
        $sep = str_contains($returnTo, '?') ? '&' : '?';
        redirect($returnTo . $sep . 'auth=login');
    }
}

$pageTitle = 'Giriş';
require __DIR__ . '/../../includes/header.php';
?>

<div class="auth-card">
    <h1>Giriş yap</h1>
    <p class="muted">Müşteri veya işletme hesabınla devam et.</p>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" data-account-validate="login" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
        <div class="form-group">
            <label for="email">E-posta</label>
            <input type="email" id="email" name="email" required autocomplete="email" inputmode="email" placeholder="ornek@mail.com" value="<?= e($_POST['email'] ?? '') ?>">
            <p class="auth-field__error" data-field-error hidden></p>
        </div>
        <div class="form-group">
            <label for="telefon">Telefon</label>
            <input type="tel" id="telefon" name="telefon" required autocomplete="tel" inputmode="numeric" placeholder="05xxxxxxxxx" maxlength="11" pattern="05[0-9]{9}" title="11 rakam, 05 ile başlamalı" value="<?= e($_POST['telefon'] ?? '') ?>">
            <p class="auth-field__error" data-field-error hidden></p>
        </div>
        <div class="form-group">
            <label for="sifre">Şifre</label>
            <input type="password" id="sifre" name="sifre" required>
        </div>
        <button class="btn btn-primary btn-block" type="submit">Giriş yap</button>
    </form>

    <p class="muted" style="margin-top:1rem">
        Hesabın yok mu?
        <a href="<?= e(url('/pages/auth/kayit.php?return_to=' . rawurlencode($returnTo))) ?>"><strong>Kayıt ol</strong></a>
        ·
        <a href="<?= e(url('/pages/auth/isletme_kayit.php')) ?>"><strong>İşletme ol</strong></a>
    </p>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>

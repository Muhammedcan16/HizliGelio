<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

if (is_logged_in()) {
    $user = current_user();
    $rol = (string) ($user['rol'] ?? 'musteri');
    redirect($rol === 'musteri' ? safe_return_to($_GET['return_to'] ?? null) : role_home($rol));
}

$pending = otp_pending();
$returnTo = safe_return_to($_POST['return_to'] ?? $_GET['return_to'] ?? null);
$fromModal = !empty($_POST['from_modal']);
$error = '';
$success = '';

if (!$pending && empty($_SESSION['otp_auth_user'])) {
    flash('error', 'Önce giriş veya kayıt adımını tamamla.');
    redirect('/pages/auth/giris.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'verify');
    $returnTo = safe_return_to($_POST['return_to'] ?? null);

    if ($action === 'resend') {
        $pending = otp_pending();
        if (!$pending) {
            $error = 'Yeniden gönderilecek kod bulunamadı.';
        } else {
            $otp = otp_create_and_send(
                $pdo,
                (string) $pending['kanal'],
                (string) $pending['hedef'],
                (string) $pending['amac'],
                isset($pending['kullanici_id']) ? (int) $pending['kullanici_id'] : null,
                ['return_to' => $returnTo]
            );
            if ($otp['ok']) {
                $success = $otp['message'];
                if ($fromModal) {
                    flash('success', $success);
                    $sep = str_contains($returnTo, '?') ? '&' : '?';
                    redirect($returnTo . $sep . 'auth=verify');
                }
            } else {
                $error = $otp['message'];
            }
        }
    } else {
        $otpId = (int) ($_POST['otp_id'] ?? ($pending['otp_id'] ?? 0));
        $code = trim((string) ($_POST['otp_kod'] ?? ''));
        $sonuc = otp_verify($pdo, $otpId, $code);

        if (!$sonuc['ok']) {
            $error = $sonuc['message'];
        } else {
            $userId = (int) ($sonuc['kullanici_id'] ?? ($_SESSION['otp_auth_user'] ?? 0));
            if ($userId < 1) {
                $error = 'Kullanıcı bulunamadı.';
            } else {
                $stmt = $pdo->prepare('SELECT * FROM kullanicilar WHERE id = ? LIMIT 1');
                $stmt->execute([$userId]);
                $user = $stmt->fetch();
                if (!$user) {
                    $error = 'Kullanıcı bulunamadı.';
                } elseif (($user['rol'] ?? '') === 'musteri' && musteri_hesabi_askida($pdo, (int) $user['id'])) {
                    otp_clear_pending();
                    $error = 'Bu hesap askıya alınmış. Giriş yapılamaz.';
                } else {
                    otp_mark_user_verified($pdo, $userId, (string) $sonuc['kanal']);
                    otp_clear_pending();
                    login_user($user);
                    if (($user['rol'] ?? '') === 'musteri') {
                        sync_musteri_varsayilan_adres($pdo, (int) $user['id']);
                    }
                    flash('success', 'Hoş geldiniz, ' . $user['ad'] . '!');
                    $rol = (string) ($user['rol'] ?? 'musteri');
                    redirect($rol === 'musteri' ? $returnTo : role_home($rol));
                }
            }
        }
    }

    if ($fromModal && $error !== '') {
        flash('error', $error);
        $sep = str_contains($returnTo, '?') ? '&' : '?';
        redirect($returnTo . $sep . 'auth=verify');
    }
}

$pending = otp_pending();
$pageTitle = 'Doğrulama';
require __DIR__ . '/../../includes/header.php';
?>

<div class="auth-card">
    <h1>Doğrulama kodu</h1>
    <?php if ($pending): ?>
        <p class="muted">
            Kod e-posta ile
            <strong><?= e(otp_mask_target((string) $pending['kanal'], (string) $pending['hedef'])) ?></strong>
            adresine gönderildi.
        </p>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success"><?= e($success) ?></div>
    <?php endif; ?>

    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
        <input type="hidden" name="otp_id" value="<?= (int) ($pending['otp_id'] ?? 0) ?>">
        <input type="hidden" name="action" value="verify">
        <div class="form-group">
            <label for="otp_kod">6 haneli kod</label>
            <input type="text" id="otp_kod" name="otp_kod" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" required autocomplete="one-time-code" placeholder="••••••">
        </div>
        <button class="btn btn-primary btn-block" type="submit">Onayla ve giriş yap</button>
    </form>

    <form method="post" style="margin-top:0.75rem">
        <?= csrf_field() ?>
        <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
        <input type="hidden" name="action" value="resend">
        <button class="btn btn-ghost btn-block" type="submit">Kodu yeniden gönder</button>
    </form>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>

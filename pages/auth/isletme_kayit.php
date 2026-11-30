<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

if (is_logged_in()) {
    $user = current_user();
    $rol = (string) ($user['rol'] ?? '');
    if ($rol === 'yonetici') {
        if (yonetim_site_onizlemesi()) {
            flash('error', 'Önizlemede işletme kaydı yönetim oturumunu kapatır.');
            redirect('/pages/musteri/index.php');
        }
        redirect('/pages/yonetim/index.php');
    }
    if ($rol === 'musteri') {
        redirect('/pages/musteri/index.php');
    }
    if ($rol === 'isletme') {
        $hasBiz = $pdo->prepare('SELECT id FROM isletmeler WHERE kullanici_id = ? LIMIT 1');
        $hasBiz->execute([(int) $user['id']]);
        if ($hasBiz->fetch() && empty($_GET['tamamla'])) {
            redirect('/pages/isletme/index.php');
        }
    }
}

$tamamlaModu = is_logged_in() && (current_user()['rol'] ?? '') === 'isletme';
$error = '';
$isletmeTurleri = [
    'Restoran',
    'Cafe',
    'Market',
    'Fırın / Pastane',
    'Fast Food',
    'Manav',
    'Kasap',
    'Diğer',
];

kuryego_ensure_schema($pdo);
$kuryegoKayitAcik = (bool) kuryego_config('register_on_isletme_kayit', true)
    && (bool) kuryego_config('enabled', true);

$posted = [
    'owner_first_name' => '',
    'owner_last_name' => '',
    'owner_tc' => '',
    'email' => $tamamlaModu ? (string) (current_user()['email'] ?? '') : '',
    'telefon' => $tamamlaModu ? (string) (current_user()['telefon'] ?? '') : '',
    'isletme_adi' => '',
    'isletme_turu' => '',
    'vergi_no' => '',
    'vergi_dairesi' => '',
    'aciklama' => '',
    'il' => '',
    'ilce' => '',
    'mahalle' => '',
    'adres' => '',
];

if ($tamamlaModu) {
    $adParts = preg_split('/\s+/', trim((string) (current_user()['ad'] ?? '')), 2) ?: [];
    $posted['owner_first_name'] = (string) ($adParts[0] ?? '');
    $posted['owner_last_name'] = (string) ($adParts[1] ?? '');
}

/**
 * @return array{ok:bool,path:?string,abs:?string,error:?string}
 */
$prepareLogo = static function (array $file): array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'path' => null, 'abs' => null, 'error' => 'İşletme logosu zorunludur.'];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => null, 'abs' => null, 'error' => 'Logo yüklenemedi.'];
    }
    if (($file['size'] ?? 0) > 3 * 1024 * 1024) {
        return ['ok' => false, 'path' => null, 'abs' => null, 'error' => 'Logo en fazla 3 MB olabilir.'];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'path' => null, 'abs' => null, 'error' => 'Logo dosyası geçersiz.'];
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp) ?: '';
    $map = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];
    if (!isset($map[$mime])) {
        return ['ok' => false, 'path' => null, 'abs' => null, 'error' => 'Logo yalnızca JPG, PNG, WEBP veya GIF olabilir.'];
    }
    $dir = __DIR__ . '/../../uploads/isletmeler';
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return ['ok' => false, 'path' => null, 'abs' => null, 'error' => 'Upload klasörü oluşturulamadı.'];
    }
    $relative = 'uploads/isletmeler/tmp_' . bin2hex(random_bytes(6)) . '.' . $map[$mime];
    $absolute = __DIR__ . '/../../' . $relative;
    if (!move_uploaded_file($tmp, $absolute)) {
        return ['ok' => false, 'path' => null, 'abs' => null, 'error' => 'Logo kaydedilemedi.'];
    }
    return ['ok' => true, 'path' => $relative, 'abs' => $absolute, 'error' => null];
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    foreach ($posted as $key => $_) {
        $posted[$key] = trim((string) ($_POST[$key] ?? ''));
    }
    $sifre = (string) ($_POST['sifre'] ?? '');
    $sifre2 = (string) ($_POST['sifre2'] ?? '');

    if ($tamamlaModu) {
        $posted['email'] = (string) (current_user()['email'] ?? $posted['email']);
        $posted['telefon'] = (string) (current_user()['telefon'] ?? $posted['telefon']);
    }

    $yetkiliAd = trim($posted['owner_first_name'] . ' ' . $posted['owner_last_name']);
    $vergiDigits = preg_replace('/\D+/', '', $posted['vergi_no']) ?? '';
    $tcDigits = preg_replace('/\D+/', '', $posted['owner_tc']) ?? '';
    $phoneDigits = preg_replace('/\D+/', '', $posted['telefon']) ?? '';
    $adresBirlesik = trim(implode(', ', array_filter([
        $posted['mahalle'],
        $posted['ilce'],
        $posted['il'],
        $posted['adres'],
    ], static fn ($v) => trim((string) $v) !== '')));

    $logoFile = $_FILES['logo'] ?? [];

    if (
        $posted['owner_first_name'] === ''
        || $posted['owner_last_name'] === ''
        || $posted['email'] === ''
        || $posted['telefon'] === ''
        || $posted['isletme_adi'] === ''
        || $posted['isletme_turu'] === ''
        || $posted['adres'] === ''
        || (!$tamamlaModu && $sifre === '')
        || ($tamamlaModu && $kuryegoKayitAcik && $sifre === '')
    ) {
        $error = 'Yetkili ad/soyad, e-posta, telefon, işletme adı, tür, adres detayı'
            . (($tamamlaModu && $kuryegoKayitAcik) || !$tamamlaModu ? ' ve şifre' : '')
            . ' zorunludur.';
    } elseif (!filter_var($posted['email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'Geçerli bir e-posta girin.';
    } elseif (strlen($tcDigits) !== 11) {
        $error = 'Yetkili TC kimlik no 11 haneli olmalıdır.';
    } elseif (strlen($vergiDigits) !== 10) {
        $error = 'Vergi numarası 10 haneli olmalıdır (KuryeGO kaydı için zorunlu).';
    } elseif (strlen($phoneDigits) < 10) {
        $error = 'Telefon en az 10 rakam içermelidir.';
    } elseif (!in_array($posted['isletme_turu'], $isletmeTurleri, true)) {
        $error = 'Geçerli bir işletme türü seçin.';
    } elseif ($posted['il'] === '' || $posted['ilce'] === '' || $posted['mahalle'] === '') {
        $error = 'İl, ilçe ve mahalle seçimi zorunludur.';
    } elseif (!location_valid($posted['il'], $posted['ilce'], $posted['mahalle'])) {
        $error = 'Seçilen il / ilçe / mahalle geçersiz.';
    } elseif (strlen($sifre) < 6 && (!$tamamlaModu || $kuryegoKayitAcik)) {
        $error = 'Şifre en az 6 karakter olmalı.';
    } elseif (!$tamamlaModu && $sifre !== $sifre2) {
        $error = 'Şifreler eşleşmiyor.';
    } elseif ($tamamlaModu && $kuryegoKayitAcik && $sifre !== '' && $sifre !== $sifre2) {
        $error = 'Şifreler eşleşmiyor.';
    } else {
        $logoPrep = $prepareLogo(is_array($logoFile) ? $logoFile : []);
        if (!$logoPrep['ok']) {
            $error = (string) ($logoPrep['error'] ?? 'Logo zorunlu.');
        } else {
            $runKayit = static function () use (
                $pdo,
                $posted,
                $yetkiliAd,
                $vergiDigits,
                $tcDigits,
                $phoneDigits,
                $adresBirlesik,
                $sifre,
                $tamamlaModu,
                $kuryegoKayitAcik,
                $logoPrep
            ): array {
                $userId = 0;
                $isletmeId = 0;

                if ($tamamlaModu) {
                    $userId = (int) current_user()['id'];
                    $exists = $pdo->prepare('SELECT id FROM isletmeler WHERE kullanici_id = ? LIMIT 1');
                    $exists->execute([$userId]);
                    if ($exists->fetch()) {
                        return ['ok' => false, 'error' => 'İşletme kaydı zaten var.', 'redirect' => '/pages/isletme/index.php'];
                    }
                } else {
                    $check = $pdo->prepare('SELECT id FROM kullanicilar WHERE email = ?');
                    $check->execute([$posted['email']]);
                    if ($check->fetch()) {
                        return ['ok' => false, 'error' => 'Bu e-posta zaten kayıtlı.', 'redirect' => null];
                    }
                }

                $pdo->beginTransaction();
                try {
                    if (!$tamamlaModu) {
                        $userStmt = $pdo->prepare(
                            'INSERT INTO kullanicilar (ad, email, telefon, sifre, rol, adres, il, ilce, mahalle)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                        );
                        $userStmt->execute([
                            $yetkiliAd,
                            $posted['email'],
                            $posted['telefon'],
                            password_hash($sifre, PASSWORD_DEFAULT),
                            'isletme',
                            $posted['adres'] !== '' ? $posted['adres'] : null,
                            $posted['il'],
                            $posted['ilce'],
                            $posted['mahalle'],
                        ]);
                        $userId = (int) $pdo->lastInsertId();
                    }

                    $bizStmt = $pdo->prepare(
                        'INSERT INTO isletmeler
                         (kullanici_id, isletme_adi, isletme_turu, yetkili_ad, vergi_no, vergi_dairesi, aciklama,
                          durum, il, ilce, mahalle, adres, owner_tc, owner_first_name, owner_last_name, logo)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $bizStmt->execute([
                        $userId,
                        $posted['isletme_adi'],
                        $posted['isletme_turu'],
                        $yetkiliAd,
                        $vergiDigits,
                        $posted['vergi_dairesi'] !== '' ? $posted['vergi_dairesi'] : null,
                        $posted['aciklama'] !== '' ? $posted['aciklama'] : null,
                        'beklemede',
                        $posted['il'],
                        $posted['ilce'],
                        $posted['mahalle'],
                        $posted['adres'],
                        $tcDigits,
                        $posted['owner_first_name'],
                        $posted['owner_last_name'],
                        $logoPrep['path'],
                    ]);
                    $isletmeId = (int) $pdo->lastInsertId();

                    // Logo dosyasını kalıcı ada taşı
                    $finalRel = 'uploads/isletmeler/' . $isletmeId . '_' . bin2hex(random_bytes(4)) . '.' . pathinfo((string) $logoPrep['path'], PATHINFO_EXTENSION);
                    $finalAbs = __DIR__ . '/../../' . $finalRel;
                    @rename((string) $logoPrep['abs'], $finalAbs);
                    if (is_file($finalAbs)) {
                        $pdo->prepare('UPDATE isletmeler SET logo = ? WHERE id = ?')->execute([$finalRel, $isletmeId]);
                        $logoAbsForKg = $finalAbs;
                    } else {
                        $logoAbsForKg = (string) $logoPrep['abs'];
                    }

                    $pdo->commit();
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    if (!empty($logoPrep['abs']) && is_file((string) $logoPrep['abs'])) {
                        @unlink((string) $logoPrep['abs']);
                    }
                    return ['ok' => false, 'error' => 'Kayıt sırasında bir hata oluştu.', 'redirect' => null];
                }

                $kgMsg = '';
                if ($kuryegoKayitAcik) {
                    $kgPass = $sifre;
                    $kg = kuryego_register_business([
                        'company_name' => $posted['isletme_adi'],
                        'tax_number' => $vergiDigits,
                        'address' => $adresBirlesik,
                        'owner_first_name' => $posted['owner_first_name'],
                        'owner_last_name' => $posted['owner_last_name'],
                        'owner_tc' => $tcDigits,
                        'owner_email' => $posted['email'],
                        'password' => $kgPass,
                        'phone_mobile' => $phoneDigits,
                    ], $logoAbsForKg ?? (string) $logoPrep['abs']);

                    if ($kg['ok']) {
                        kuryego_isletme_kayit_sonrasi($pdo, $isletmeId, $posted['email'], $kgPass, $kg);
                        $kgMsg = ' KuryeGO hesabın da oluşturuldu (onay bekliyor).';
                    } else {
                        $pdo->prepare("UPDATE isletmeler SET kuryego_status = 'error', kuryego_email = ? WHERE id = ?")
                            ->execute([$posted['email'], $isletmeId]);
                        $kgMsg = ' KuryeGO kaydı şimdilik tamamlanamadı: ' . ($kg['error'] ?? 'bağlantı hatası')
                            . ' Yönetim daha sonra bağlayabilir.';
                    }
                }

                if (!$tamamlaModu) {
                    login_user([
                        'id' => $userId,
                        'ad' => $yetkiliAd,
                        'email' => $posted['email'],
                        'rol' => 'isletme',
                        'telefon' => $posted['telefon'],
                        'adres' => $posted['adres'],
                        'il' => $posted['il'],
                        'ilce' => $posted['ilce'],
                        'mahalle' => $posted['mahalle'],
                    ]);
                }

                return [
                    'ok' => true,
                    'error' => null,
                    'redirect' => '/pages/isletme/index.php',
                    'flash' => 'İşletme hesabın oluşturuldu.' . $kgMsg
                        . ' HızlıGelio ve KuryeGO onaylarından sonra platform kuryesi kullanılabilir.',
                ];
            };

            $result = $runKayit();
            if (!empty($result['redirect']) && !empty($result['ok'])) {
                flash('success', (string) ($result['flash'] ?? 'Kayıt tamamlandı.'));
                redirect((string) $result['redirect']);
            }
            if (!empty($result['redirect']) && empty($result['ok']) && ($result['error'] ?? '') === 'İşletme kaydı zaten var.') {
                redirect((string) $result['redirect']);
            }
            $error = (string) ($result['error'] ?? 'Kayıt başarısız.');
            if (!empty($logoPrep['abs']) && is_file((string) $logoPrep['abs'])) {
                @unlink((string) $logoPrep['abs']);
            }
        }
    }
}

$iller = location_iller();
$ilceler = $posted['il'] !== '' ? location_ilceler($posted['il']) : [];
$mahalleler = ($posted['il'] !== '' && $posted['ilce'] !== '')
    ? location_mahalleler($posted['il'], $posted['ilce'])
    : [];

$pageTitle = 'İşletme Kaydı';
$bodyClass = 'page-auth';
require __DIR__ . '/../../includes/header.php';
?>

<div class="auth-card auth-card--wide">
    <div class="auth-card__intro">
        <p class="auth-eyebrow">İş ortağı ol</p>
        <h1>HızlıGelio işletmesi ol</h1>
        <p class="muted">
            Bu form ile HızlıGelio hesabın açılır;
            <?php if ($kuryegoKayitAcik): ?>
                aynı anda <strong>KuryeGO</strong> işyeri kaydı da oluşturulur.
                KuryeGO admin onayı sonrası platform kuryesi kullanılabilir.
            <?php else: ?>
                platform kuryesi için KuryeGO bağlantısı yönetim tarafından yapılır.
            <?php endif; ?>
        </p>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" class="auth-form" id="isletmeKayitForm" enctype="multipart/form-data"
          data-lokasyon-api="<?= e(url('/api/lokasyon.php')) ?>">
        <?= csrf_field() ?>

        <h2 class="form-section-title">Yetkili bilgileri</h2>
        <div class="form-grid form-grid--3">
            <div class="form-group">
                <label for="owner_first_name">Ad</label>
                <input type="text" id="owner_first_name" name="owner_first_name" required
                       value="<?= e($posted['owner_first_name']) ?>">
            </div>
            <div class="form-group">
                <label for="owner_last_name">Soyad</label>
                <input type="text" id="owner_last_name" name="owner_last_name" required
                       value="<?= e($posted['owner_last_name']) ?>">
            </div>
            <div class="form-group">
                <label for="owner_tc">TC kimlik no</label>
                <input type="text" id="owner_tc" name="owner_tc" required maxlength="11" inputmode="numeric"
                       pattern="\d{11}" value="<?= e($posted['owner_tc']) ?>" placeholder="11 hane">
            </div>
        </div>
        <div class="form-grid form-grid--2">
            <div class="form-group">
                <label for="email">E-posta</label>
                <input type="email" id="email" name="email" required value="<?= e($posted['email']) ?>"
                    <?= !empty($tamamlaModu) ? 'readonly' : '' ?>>
            </div>
            <div class="form-group">
                <label for="telefon">Cep telefonu</label>
                <input type="tel" id="telefon" name="telefon" required value="<?= e($posted['telefon']) ?>"
                    <?= !empty($tamamlaModu) ? 'readonly' : '' ?> placeholder="05xxxxxxxxx">
            </div>
        </div>

        <h2 class="form-section-title">İşletme bilgileri</h2>
        <div class="form-grid form-grid--2">
            <div class="form-group">
                <label for="isletme_adi">İşletme adı</label>
                <input type="text" id="isletme_adi" name="isletme_adi" required value="<?= e($posted['isletme_adi']) ?>">
            </div>
            <div class="form-group">
                <label for="isletme_turu">İşletme türü</label>
                <select id="isletme_turu" name="isletme_turu" required>
                    <option value="">Tür seçin</option>
                    <?php foreach ($isletmeTurleri as $tur): ?>
                        <option value="<?= e($tur) ?>" <?= $posted['isletme_turu'] === $tur ? 'selected' : '' ?>><?= e($tur) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-grid form-grid--2">
            <div class="form-group">
                <label for="vergi_no">Vergi numarası</label>
                <input type="text" id="vergi_no" name="vergi_no" required maxlength="10" inputmode="numeric"
                       pattern="\d{10}" value="<?= e($posted['vergi_no']) ?>" placeholder="10 hane">
            </div>
            <div class="form-group">
                <label for="vergi_dairesi">Vergi dairesi (opsiyonel)</label>
                <input type="text" id="vergi_dairesi" name="vergi_dairesi" value="<?= e($posted['vergi_dairesi']) ?>">
            </div>
        </div>

        <div class="form-group form-group--full">
            <label for="logo">İşletme logosu</label>
            <input type="file" id="logo" name="logo" accept="image/jpeg,image/png,image/webp,image/gif" required>
            <small class="muted">JPG / PNG / WEBP / GIF · max 3 MB · KuryeGO kaydı için zorunlu</small>
        </div>

        <div class="form-group form-group--full">
            <label for="aciklama">İşletme hakkında (opsiyonel)</label>
            <textarea id="aciklama" name="aciklama" rows="3" placeholder="Kısa açıklama, çalışma saatleri vb."><?= e($posted['aciklama']) ?></textarea>
        </div>

        <h2 class="form-section-title">İşletme adresi</h2>
        <div class="form-grid form-grid--3 loc-pickers">
            <?php
            render_location_picker('il', 'İl', 'İl seçin', $iller, $posted['il'], false, true);
            render_location_picker('ilce', 'İlçe', 'İlçe seçin', $ilceler, $posted['ilce'], $posted['il'] === '', true);
            render_location_picker('mahalle', 'Mahalle', 'Mahalle seçin', $mahalleler, $posted['mahalle'], $posted['ilce'] === '', true);
            ?>
        </div>

        <div class="form-group form-group--full">
            <label for="adres">Adres detayı</label>
            <textarea id="adres" name="adres" rows="3" required placeholder="Cadde, sokak, bina no..."><?= e($posted['adres']) ?></textarea>
        </div>

        <h2 class="form-section-title">Hesap şifresi<?= $kuryegoKayitAcik ? ' (HızlıGelio + KuryeGO)' : '' ?></h2>
        <div class="form-grid form-grid--2">
            <div class="form-group">
                <label for="sifre">Şifre</label>
                <input type="password" id="sifre" name="sifre" <?= (!$tamamlaModu || $kuryegoKayitAcik) ? 'required' : '' ?>
                       autocomplete="new-password" minlength="6">
            </div>
            <div class="form-group">
                <label for="sifre2">Şifre tekrar</label>
                <input type="password" id="sifre2" name="sifre2" <?= (!$tamamlaModu || $kuryegoKayitAcik) ? 'required' : '' ?>
                       autocomplete="new-password" minlength="6">
            </div>
        </div>
        <?php if ($kuryegoKayitAcik): ?>
            <p class="muted" style="margin:-0.35rem 0 1rem;font-size:0.85rem">
                Aynı şifre KuryeGO işyeri hesabında da kullanılır. KuryeGO admin onayından sonra platform kuryesi açılır.
            </p>
        <?php endif; ?>

        <div class="auth-form__actions">
            <button class="btn btn-primary" type="submit"><?= !empty($tamamlaModu) ? 'İşletme bilgilerini kaydet' : 'İşletme kaydını tamamla' ?></button>
            <?php if (empty($tamamlaModu)): ?>
                <p class="muted" style="margin:0.75rem 0 0">Zaten hesabın var mı? <a href="<?= e(url('/pages/musteri/index.php?auth=login')) ?>"><strong>Giriş yap</strong></a></p>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>

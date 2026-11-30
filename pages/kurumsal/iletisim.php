<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

$pageTitle = 'İletişim';
$legalLead = 'Sorularınız, önerileriniz ve iş birliği talepleriniz için bize ulaşın.';

$iletisimMesaj = '';
$iletisimHata = '';
$posted = ['ad' => '', 'email' => '', 'konu' => '', 'mesaj' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $posted['ad'] = trim((string) ($_POST['ad'] ?? ''));
    $posted['email'] = trim((string) ($_POST['email'] ?? ''));
    $posted['konu'] = trim((string) ($_POST['konu'] ?? ''));
    $posted['mesaj'] = trim((string) ($_POST['mesaj'] ?? ''));

    if ($posted['ad'] === '' || $posted['email'] === '' || $posted['mesaj'] === '') {
        $iletisimHata = 'Ad, e-posta ve mesaj zorunludur.';
    } elseif (!filter_var($posted['email'], FILTER_VALIDATE_EMAIL)) {
        $iletisimHata = 'Geçerli bir e-posta girin.';
    } else {
        $iletisimMesaj = 'Mesajınız alındı. En kısa sürede dönüş yapacağız.';
        $posted = ['ad' => '', 'email' => '', 'konu' => '', 'mesaj' => ''];
    }
}

$bodyClass = 'page-legal';
require __DIR__ . '/../../includes/header.php';
?>
<article class="legal-page">
    <header class="legal-page__head">
        <p class="legal-page__eyebrow">HızlıGelio</p>
        <h1><?= e($pageTitle) ?></h1>
        <p class="legal-page__lead"><?= e($legalLead) ?></p>
    </header>

    <div class="legal-page__body prose">
        <h2>İletişim bilgileri</h2>
        <ul>
            <li><strong>Genel:</strong> <a href="mailto:info@hizligelio.test">info@hizligelio.test</a></li>
            <li><strong>Destek:</strong> <a href="mailto:destek@hizligelio.test">destek@hizligelio.test</a></li>
            <li><strong>Telefon:</strong> 0850 000 00 00</li>
            <li><strong>Adres:</strong> Bursa, Türkiye</li>
        </ul>

        <h2>Mesaj gönder</h2>
        <?php if ($iletisimMesaj !== ''): ?>
            <div class="alert alert-success"><?= e($iletisimMesaj) ?></div>
        <?php endif; ?>
        <?php if ($iletisimHata !== ''): ?>
            <div class="alert alert-error"><?= e($iletisimHata) ?></div>
        <?php endif; ?>

        <form method="post" class="auth-form contact-form">
            <?= csrf_field() ?>
            <div class="form-grid form-grid--2">
                <div class="form-group">
                    <label for="ad">Ad soyad</label>
                    <input type="text" id="ad" name="ad" required value="<?= e($posted['ad']) ?>">
                </div>
                <div class="form-group">
                    <label for="email">E-posta</label>
                    <input type="email" id="email" name="email" required value="<?= e($posted['email']) ?>">
                </div>
            </div>
            <div class="form-group form-group--full">
                <label for="konu">Konu</label>
                <input type="text" id="konu" name="konu" value="<?= e($posted['konu']) ?>" placeholder="Sipariş, ortaklık, KVKK…">
            </div>
            <div class="form-group form-group--full">
                <label for="mesaj">Mesaj</label>
                <textarea id="mesaj" name="mesaj" rows="5" required placeholder="Mesajınızı yazın"><?= e($posted['mesaj']) ?></textarea>
            </div>
            <button class="btn btn-primary" type="submit">Gönder</button>
        </form>
    </div>
</article>
<?php require __DIR__ . '/../../includes/footer.php'; ?>

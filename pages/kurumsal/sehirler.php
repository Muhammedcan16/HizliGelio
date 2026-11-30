<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

$pageTitle = "Türkiye'deki tüm şehirler";
$legalLead = 'HızlıGelio teslimat ağı genişliyor. Aşağıda platformda tanımlı iller listelenir.';
$iller = location_iller();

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
        <p>Adres seçiminde kullanılan il listesi (alfabetik). Hizmet kapsamı işletmelerin aktif olduğu bölgelerle sınırlıdır; yeni şehirlerde işletme ortaklıkları arttıkça teslimat alanı genişler.</p>
        <p><strong><?= count($iller) ?></strong> il tanımlı.</p>
        <div class="city-grid">
            <?php foreach ($iller as $il): ?>
                <a
                    class="city-chip"
                    href="<?= e(url('/pages/musteri/index.php?il=' . rawurlencode($il))) ?>"
                ><?= e($il) ?></a>
            <?php endforeach; ?>
        </div>
        <h2>İşletmenizi ekleyin</h2>
        <p>Şehrinizde hizmet vermek için <a href="<?= e(url('/pages/auth/isletme_kayit.php')) ?>">iş ortağı kaydı</a> oluşturabilirsiniz.</p>
    </div>
</article>
<?php require __DIR__ . '/../../includes/footer.php'; ?>

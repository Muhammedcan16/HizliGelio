<?php

declare(strict_types=1);

/**
 * Kurumsal / yasal sayfa iskeleti.
 *
 * @var string $pageTitle
 * @var string $legalLead  Kısa giriş
 * @var string $legalBody  HTML içerik (güvenilir sabit metin)
 */
$bodyClass = 'page-legal';
require __DIR__ . '/header.php';
?>
<article class="legal-page">
    <header class="legal-page__head">
        <p class="legal-page__eyebrow">HızlıGelio</p>
        <h1><?= e($pageTitle) ?></h1>
        <?php if (!empty($legalLead)): ?>
            <p class="legal-page__lead"><?= e($legalLead) ?></p>
        <?php endif; ?>
    </header>
    <div class="legal-page__body prose">
        <?= $legalBody ?>
    </div>
</article>
<?php require __DIR__ . '/footer.php'; ?>

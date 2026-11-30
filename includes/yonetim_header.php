<?php

declare(strict_types=1);

$user = current_user();
$flash = get_flash();
$pageTitle = $pageTitle ?? 'Yönetim';
$yonetimNav = $yonetimNav ?? 'ozet';

global $pdo;
$yonetimDestekOkunmamis = 0;
$yonetimBekleyenIsletme = 0;
if ($pdo instanceof PDO) {
    try {
        $yonetimDestekOkunmamis = (int) $pdo->query(
            "SELECT COUNT(*) FROM isletme_destek_mesajlari
             WHERE gonderen = 'isletme' AND okundu = 0"
        )->fetchColumn();
    } catch (Throwable $e) {
        $yonetimDestekOkunmamis = 0;
    }
    try {
        $yonetimBekleyenIsletme = (int) $pdo->query(
            "SELECT COUNT(*) FROM isletmeler WHERE durum = 'beklemede'"
        )->fetchColumn();
    } catch (Throwable $e) {
        $yonetimBekleyenIsletme = 0;
    }
}

$panelUserAd = (string) ($user['ad'] ?? 'Yönetici');
$panelUserInitial = $panelUserAd !== ''
    ? mb_strtoupper(mb_substr($panelUserAd, 0, 1, 'UTF-8'), 'UTF-8')
    : 'Y';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e($pageTitle) ?> · Yönetim · <?= e(app_config('name')) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(url('/assets/css/style.css')) ?>?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body class="layout-crm layout-crm--admin">
<aside class="crm-sidebar" id="crmSidebar">
    <div class="crm-sidebar__brand">
        <a class="crm-sidebar__logo" href="<?= e(url('/pages/yonetim/index.php')) ?>" aria-label="<?= e(app_config('name')) ?>">
            <img src="<?= e(url('/assets/img/hizligelio-logo.png')) ?>" alt="<?= e(app_config('name')) ?>" width="140" height="40">
        </a>
        <div class="crm-sidebar__brand-text">
            <strong>Yönetim</strong>
            <small>Kontrol paneli</small>
        </div>
    </div>

    <nav class="crm-sidebar__nav" aria-label="Yönetim menü">
        <a class="<?= $yonetimNav === 'ozet' ? 'is-active' : '' ?>" href="<?= e(url('/pages/yonetim/index.php')) ?>">
            <span class="crm-nav-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
            </span>
            <span class="crm-nav-txt">Özet</span>
        </a>
        <a class="<?= $yonetimNav === 'isletmeler' ? 'is-active' : '' ?>" href="<?= e(url('/pages/yonetim/isletmeler.php')) ?>">
            <span class="crm-nav-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6"/></svg>
            </span>
            <span class="crm-nav-txt">İşletmeler</span>
            <?php if ($yonetimBekleyenIsletme > 0): ?>
                <span class="crm-nav-badge"><?= $yonetimBekleyenIsletme ?></span>
            <?php endif; ?>
        </a>
        <a class="<?= $yonetimNav === 'musteriler' ? 'is-active' : '' ?>" href="<?= e(url('/pages/yonetim/musteriler.php')) ?>">
            <span class="crm-nav-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>
            </span>
            <span class="crm-nav-txt">Müşteriler</span>
        </a>
        <a class="<?= $yonetimNav === 'siparisler' ? 'is-active' : '' ?>" href="<?= e(url('/pages/yonetim/siparisler.php')) ?>">
            <span class="crm-nav-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></svg>
            </span>
            <span class="crm-nav-txt">Siparişler</span>
        </a>
        <a class="<?= $yonetimNav === 'muhasebe' ? 'is-active' : '' ?>" href="<?= e(url('/pages/yonetim/muhasebe.php')) ?>">
            <span class="crm-nav-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19V5M4 19h16M8 16V10M12 16V7M16 16v-4"/></svg>
            </span>
            <span class="crm-nav-txt">Muhasebe</span>
        </a>
        <a class="<?= $yonetimNav === 'kategoriler' ? 'is-active' : '' ?>" href="<?= e(url('/pages/yonetim/kategoriler.php')) ?>">
            <span class="crm-nav-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z"/></svg>
            </span>
            <span class="crm-nav-txt">Kategoriler</span>
        </a>
        <a class="<?= $yonetimNav === 'reklamlar' ? 'is-active' : '' ?>" href="<?= e(url('/pages/yonetim/reklamlar.php')) ?>">
            <span class="crm-nav-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 11l18-5v12L3 13v-2z"/><path d="M11.5 6.5v11"/></svg>
            </span>
            <span class="crm-nav-txt">Reklamlar</span>
        </a>
        <a class="<?= $yonetimNav === 'destek' ? 'is-active' : '' ?>" href="<?= e(url('/pages/yonetim/destek.php')) ?>">
            <span class="crm-nav-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a4 4 0 0 1-4 4H8l-5 3V7a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4z"/></svg>
            </span>
            <span class="crm-nav-txt">İşletme destek</span>
            <?php if ($yonetimDestekOkunmamis > 0): ?>
                <span class="crm-nav-badge"><?= $yonetimDestekOkunmamis ?></span>
            <?php endif; ?>
        </a>
    </nav>

    <div class="crm-sidebar__foot">
        <div class="crm-sidebar__user">
            <span class="crm-sidebar__avatar" aria-hidden="true"><?= e($panelUserInitial) ?></span>
            <div>
                <strong><?= e($panelUserAd) ?></strong>
                <small><?= e((string) ($user['email'] ?? '')) ?></small>
            </div>
        </div>
    </div>
</aside>

<div class="crm-shell">
    <header class="crm-topbar">
        <button type="button" class="crm-menu-btn" id="crmMenuBtn" aria-label="Menüyü aç/kapat" aria-controls="crmSidebar">
            <span></span><span></span><span></span>
        </button>
        <div class="crm-topbar__title">
            <p class="crm-topbar__eyebrow">Yönetim paneli</p>
            <h1><?= e($pageTitle) ?></h1>
        </div>
        <div class="crm-topbar__actions">
            <button type="button" class="btn btn-ghost btn-sm" id="crmSiteBtn">Siteyi aç</button>
            <button type="button" class="btn btn-ghost btn-sm crm-topbar__settings" id="crmAyarlarBtn" aria-label="Ayarlar">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9c.3.6.9 1 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/></svg>
                Ayarlar
            </button>
            <a class="btn btn-ghost btn-sm crm-topbar__logout" href="<?= e(url('/pages/yonetim/cikis.php')) ?>">Çıkış yap</a>
        </div>
    </header>

    <main class="crm-main">
        <div class="crm-content">
            <?php if ($flash): ?>
                <div
                    class="toast-notify toast-notify--<?= e($flash['type']) ?> is-visible"
                    id="toastNotify"
                    role="status"
                    aria-live="polite"
                >
                    <div class="toast-notify__body">
                        <span class="toast-notify__icon" aria-hidden="true"><?= ($flash['type'] ?? '') === 'error' ? '!' : '✓' ?></span>
                        <p class="toast-notify__text"><?= e($flash['message']) ?></p>
                    </div>
                    <button type="button" class="toast-notify__close" data-toast-close aria-label="Kapat">×</button>
                </div>
            <?php endif; ?>

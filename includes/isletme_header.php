<?php

declare(strict_types=1);

$user = current_user();
$flash = get_flash();
$pageTitle = $pageTitle ?? 'İşletme Paneli';
$isletmeNav = $isletmeNav ?? 'ozet';

global $pdo;
$panelIsletmeAdi = 'İşletme';
$panelBekleyen = 0;
$panelDestekOkunmamis = 0;
$panelIsletmeId = 0;
$panelIsletme = null;
if ($pdo instanceof PDO && $user) {
    ensure_isletme_harita_link_column($pdo);
    ensure_isletme_calisma_columns($pdo);
    $bizStmt = $pdo->prepare('SELECT * FROM isletmeler WHERE kullanici_id = ? LIMIT 1');
    $bizStmt->execute([(int) $user['id']]);
    $bizRow = $bizStmt->fetch();
    if ($bizRow) {
        $panelIsletme = $bizRow;
        $panelIsletmeAdi = (string) $bizRow['isletme_adi'];
        $bizId = (int) $bizRow['id'];
        $panelIsletmeId = $bizId;
        if ($bizId > 0) {
            $bekStmt = $pdo->prepare(
                "SELECT COUNT(*) FROM siparisler
                 WHERE isletme_id = ? AND durum IN ('hazirlaniyor', 'beklemede')"
            );
            $bekStmt->execute([$bizId]);
            $panelBekleyen = (int) $bekStmt->fetchColumn();

            try {
                $dstStmt = $pdo->prepare(
                    "SELECT COUNT(*) FROM isletme_destek_mesajlari
                     WHERE isletme_id = ? AND gonderen = 'destek' AND okundu = 0"
                );
                $dstStmt->execute([$bizId]);
                $panelDestekOkunmamis = (int) $dstStmt->fetchColumn();
            } catch (Throwable $e) {
                $panelDestekOkunmamis = 0;
            }
        }
    }
}
$panelVitrinUrl = $panelIsletmeId > 0
    ? url('/pages/musteri/isletme.php?id=' . $panelIsletmeId . '&onizleme=1')
    : '';
$panelUserAd = (string) ($user['ad'] ?? '');
$panelUserInitial = $panelUserAd !== ''
    ? mb_strtoupper(mb_substr($panelUserAd, 0, 1, 'UTF-8'), 'UTF-8')
    : 'İ';
$panelOpenAyarlar = isset($_GET['ayarlar']) && (string) $_GET['ayarlar'] === '1';
$panelReturnPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '/pages/isletme/index.php');
if (str_starts_with($panelReturnPath, '/hizligelio')) {
    $panelReturnPath = substr($panelReturnPath, strlen('/hizligelio')) ?: '/pages/isletme/index.php';
}

$panelBorcUyari = null;
if (
    $pdo instanceof PDO
    && $panelIsletmeId > 0
    && is_array($panelIsletme)
    && ($isletmeNav ?? '') !== 'platform_odeme'
    && empty($_SESSION['isletme_borc_uyari_gosterildi'])
) {
    $uyariKomisyon = (float) ($panelIsletme['komisyon_orani'] ?? app_config('muhasebe.komisyon_orani', 0.10));
    $uyariOdeme = (float) ($panelIsletme['odeme_kesinti_orani'] ?? app_config('muhasebe.odeme_kesinti_orani', 0.025));
    $uyariKurye = (float) ($panelIsletme['kurye_ucreti'] ?? app_config('muhasebe.kurye_ucreti', 29.90));
    $uyari = isletme_platform_borc_uyari($pdo, $panelIsletmeId, $uyariKomisyon, $uyariOdeme, $uyariKurye);
    if (!empty($uyari['aktif'])) {
        $_SESSION['isletme_borc_uyari_gosterildi'] = 1;
        $panelBorcUyari = $uyari;
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e($pageTitle) ?> · İşletme · <?= e(app_config('name')) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(url('/assets/css/style.css')) ?>?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body class="layout-crm">
<aside class="crm-sidebar" id="crmSidebar">
    <?php
    $panelLogoRaw = trim((string) ($panelIsletme['logo'] ?? ''));
    $panelHasLogo = $panelLogoRaw !== '';
    $panelLogoSrc = $panelHasLogo
        ? isletme_logo_url($panelIsletmeId, $panelLogoRaw)
        : '';
    ?>
    <div class="crm-sidebar__brand">
        <a class="crm-sidebar__logo" href="<?= e(url('/pages/isletme/index.php')) ?>" aria-label="<?= e(app_config('name')) ?>">
            <img src="<?= e(url('/assets/img/hizligelio-logo.png')) ?>" alt="<?= e(app_config('name')) ?>" width="140" height="40">
        </a>
        <div class="crm-sidebar__biz">
            <?php if ($panelHasLogo): ?>
                <span class="crm-sidebar__biz-logo">
                    <img src="<?= e($panelLogoSrc) ?>" alt="<?= e($panelIsletmeAdi) ?>" width="96" height="48">
                </span>
            <?php endif; ?>
            <div class="crm-sidebar__brand-text">
                <strong><?= e($panelIsletmeAdi) ?></strong>
                <small>İşletme paneli</small>
            </div>
        </div>
    </div>

    <nav class="crm-sidebar__nav" aria-label="İşletme menü">
        <a class="<?= $isletmeNav === 'ozet' ? 'is-active' : '' ?>" href="<?= e(url('/pages/isletme/index.php')) ?>">
            <span class="crm-nav-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
            </span>
            <span class="crm-nav-txt">Anasayfa</span>
        </a>
        <a class="<?= $isletmeNav === 'siparisler' ? 'is-active' : '' ?>" href="<?= e(url('/pages/isletme/siparisler.php')) ?>">
            <span class="crm-nav-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></svg>
            </span>
            <span class="crm-nav-txt">Siparişler</span>
            <?php if ($panelBekleyen > 0): ?>
                <span class="crm-nav-badge"><?= $panelBekleyen ?></span>
            <?php endif; ?>
        </a>
        <a class="<?= $isletmeNav === 'kurye' ? 'is-active' : '' ?>" href="<?= e(url('/pages/isletme/kurye_cagir.php')) ?>">
            <span class="crm-nav-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><circle cx="7" cy="17" r="2.5"/><circle cx="17" cy="17" r="2.5"/><path d="M5 17H3V7l3-3h8l2 4h3v9h-2M9 4v4h6"/></svg>
            </span>
            <span class="crm-nav-txt">Kurye çağır</span>
        </a>
        <a class="<?= $isletmeNav === 'urunler' ? 'is-active' : '' ?>" href="<?= e(url('/pages/isletme/urunler.php')) ?>">
            <span class="crm-nav-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 7h16l-1.2 12.2a2 2 0 0 1-2 1.8H7.2a2 2 0 0 1-2-1.8L4 7z"/><path d="M9 7V5a3 3 0 0 1 6 0v2"/></svg>
            </span>
            <span class="crm-nav-txt">Menü / Ürünler</span>
        </a>
        <a class="<?= $isletmeNav === 'kampanyalar' ? 'is-active' : '' ?>" href="<?= e(url('/pages/isletme/kampanyalar.php')) ?>">
            <span class="crm-nav-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 12v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-7"/><path d="M4 8h16l-1.5-3.5A2 2 0 0 0 16.7 3H7.3a2 2 0 0 0-1.8 1.5L4 8z"/><path d="M12 12v7M9 12h6"/></svg>
            </span>
            <span class="crm-nav-txt">Kampanyalar</span>
        </a>
        <a class="<?= $isletmeNav === 'kategoriler' ? 'is-active' : '' ?>" href="<?= e(url('/pages/isletme/kategoriler.php')) ?>">
            <span class="crm-nav-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z"/></svg>
            </span>
            <span class="crm-nav-txt">Kategoriler</span>
        </a>
        <a class="<?= $isletmeNav === 'muhasebe' ? 'is-active' : '' ?>" href="<?= e(url('/pages/isletme/muhasebe.php')) ?>">
            <span class="crm-nav-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19V5M4 19h16M8 16V10M12 16V7M16 16v-4"/></svg>
            </span>
            <span class="crm-nav-txt">Muhasebe</span>
        </a>
        <a class="<?= $isletmeNav === 'platform_odeme' ? 'is-active' : '' ?>" href="<?= e(url('/pages/isletme/platform_odeme.php')) ?>">
            <span class="crm-nav-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
            </span>
            <span class="crm-nav-txt">Platform ödeme</span>
        </a>
        <a class="<?= $isletmeNav === 'yorumlar' ? 'is-active' : '' ?>" href="<?= e(url('/pages/isletme/yorumlar.php')) ?>">
            <span class="crm-nav-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="m12 3 2.4 4.9 5.4.8-3.9 3.8.9 5.4L12 15.9 7.2 18l.9-5.4L4.2 8.7l5.4-.8L12 3z"/></svg>
            </span>
            <span class="crm-nav-txt">Gelen yorumlar</span>
        </a>
    </nav>

    <div class="crm-sidebar__foot">
        <a class="crm-sidebar__support<?= $isletmeNav === 'destek' ? ' is-active' : '' ?>" href="<?= e(url('/pages/isletme/destek.php')) ?>">
            <span class="crm-sidebar__support-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a4 4 0 0 1-4 4H8l-5 3V7a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4z"/></svg>
            </span>
            <span>
                <strong>Destek</strong>
                <small>Mesajlaş</small>
            </span>
            <?php if ($panelDestekOkunmamis > 0): ?>
                <span class="crm-nav-badge"><?= $panelDestekOkunmamis ?></span>
            <?php endif; ?>
        </a>
        <div class="crm-sidebar__user">
            <span class="crm-sidebar__avatar" aria-hidden="true"><?= e($panelUserInitial) ?></span>
            <div>
                <strong><?= e($panelUserAd) ?></strong>
                <small><?= e($user['email'] ?? '') ?></small>
            </div>
        </div>
    </div>
</aside>

<div class="crm-shell">
    <header class="crm-topbar">
        <div class="crm-topbar__inner">
            <button type="button" class="crm-menu-btn" id="crmMenuBtn" aria-label="Menüyü aç/kapat" aria-controls="crmSidebar">
                <span></span><span></span><span></span>
            </button>
            <div class="crm-topbar__title">
                <p class="crm-topbar__eyebrow">İşletme paneli</p>
                <h1><?= e($pageTitle) ?></h1>
            </div>
            <div class="crm-topbar__actions">
                <?php if ($panelIsletmeId > 0): ?>
                    <button type="button" class="btn btn-ghost btn-sm crm-topbar__settings" id="crmAyarlarBtn">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9c.3.6.9 1 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/></svg>
                        Ayarlar
                    </button>
                    <button
                        type="button"
                        class="btn btn-primary btn-sm crm-topbar__preview"
                        id="crmVitrinBtn"
                        data-vitrin-url="<?= e($panelVitrinUrl) ?>"
                    >
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                        İşletmemi görüntüle
                    </button>
                    <a class="btn btn-ghost btn-sm crm-topbar__logout" href="<?= e(url('/pages/auth/cikis.php')) ?>">Çıkış yap</a>
                <?php endif; ?>
            </div>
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

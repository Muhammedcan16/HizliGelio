<?php

declare(strict_types=1);

$user = current_user();
$flash = get_flash();
$pageTitle = $pageTitle ?? app_config('name');
$bodyClass = $bodyClass ?? '';
$isOnizleme = vitrin_onizleme_aktif();
// İşletme paneli kendi layout'unu kullanır; müşteri sitesinde her zaman market görünümü
$isPanel = false;
$isIsletme = $user && ($user['rol'] ?? '') === 'isletme';
$isMusteri = $user && ($user['rol'] ?? '') === 'musteri';
$musteriSiparisSayisi = 0;
if ($isMusteri) {
    global $pdo;
    $siparisCountStmt = $pdo->prepare('SELECT COUNT(*) FROM siparisler WHERE musteri_id = ?');
    $siparisCountStmt->execute([(int) $user['id']]);
    $musteriSiparisSayisi = (int) $siparisCountStmt->fetchColumn();
}
$sepetDolu = cart_count() > 0;
$adresMetin = 'Teslimat adresi seçin';
$guestKonumAktif = false;
$headerAdresler = [];
if ($isMusteri) {
    global $pdo;
    $headerAdresler = musteri_adresler($pdo, (int) $user['id']);
    $varsayilanAdres = null;
    foreach ($headerAdresler as $adresRow) {
        if ((int) ($adresRow['varsayilan'] ?? 0) === 1) {
            $varsayilanAdres = $adresRow;
            break;
        }
    }
    if ($varsayilanAdres === null && $headerAdresler) {
        $varsayilanAdres = $headerAdresler[0];
    }
    $takmaAd = trim((string) ($varsayilanAdres['takma_ad'] ?? ''));
    if ($takmaAd !== '') {
        $adresMetin = $takmaAd;
    }
} elseif (!$isIsletme && !$isPanel) {
    // Misafir: tarayıcı konumu ile doldurulacak
    $adresMetin = 'Konumunuz alınıyor…';
    $guestKonumAktif = true;
}
$headerReturnTo = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$baseUrl = rtrim((string) app_config('base_url'), '/');
if ($baseUrl !== '' && str_starts_with($headerReturnTo, $baseUrl)) {
    $headerReturnTo = substr($headerReturnTo, strlen($baseUrl)) ?: '/';
}
$queryString = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY) ?? '');
if ($queryString !== '') {
    $headerReturnTo .= '?' . $queryString;
}
$q = trim((string) ($_GET['q'] ?? ''));
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e($pageTitle) ?> · <?= e(app_config('name')) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(url('/assets/css/style.css')) ?>?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body class="<?= e($bodyClass) ?><?= $isPanel ? ' layout-panel' : ' layout-market' ?>">
<?php if (!$isPanel): ?>
<div class="incentive-bar" id="incentiveBar" hidden>
    <div class="container incentive-bar__inner">
        <a class="incentive-bar__cta" href="<?= e(url($isMusteri ? '/pages/musteri/index.php' : '#')) ?>" <?= !$isMusteri ? 'data-auth-open="register"' : '' ?>>
            <span class="incentive-bar__icon" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none">
                    <path d="M4 7h16l-1.2 11.2A2 2 0 0 1 16.8 20H7.2a2 2 0 0 1-2-1.8L4 7Z" stroke="currentColor" stroke-width="1.8"/>
                    <path d="M9 7V5.5A3 3 0 0 1 12 2.5 3 3 0 0 1 15 5.5V7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                </svg>
            </span>
            <span class="incentive-bar__text">
                <?php if ($isMusteri): ?>
                    HIZLIGELIO İLE HIZLI TESLİMAT — SİPARİŞİNİ VER
                <?php else: ?>
                    İLK SİPARİŞİNDE ÜCRETSİZ TESLİMAT İÇİN KAYDOL
                <?php endif; ?>
            </span>
        </a>
        <button type="button" class="incentive-bar__close" id="incentiveBarClose" aria-label="Teşviki kapat">
            <svg width="14" height="14" viewBox="0 0 14 14" fill="none" aria-hidden="true">
                <path d="M2 2l10 10M12 2L2 12" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
            </svg>
        </button>
    </div>
</div>
<script>
(function () {
  try {
    if (localStorage.getItem('hg_incentive_closed') === '1') return;
    var bar = document.getElementById('incentiveBar');
    if (!bar) return;
    bar.hidden = false;
    document.body.classList.add('has-incentive-bar');
  } catch (e) {}
})();
</script>
<?php endif; ?>
<?php if (!empty($user) && ($user['rol'] ?? '') === 'yonetici' && yonetim_site_onizlemesi()): ?>
<div class="site-preview-bar">Yönetim önizlemesi · anasayfayı bu pencerede gezebilirsin</div>
<?php endif; ?>
<header class="site-header">
    <div class="container header-inner">
        <div class="header-left">
            <a class="brand" href="<?= e(url($isIsletme ? '/pages/musteri/index.php' : '/')) ?>" aria-label="<?= e(app_config('name')) ?>">
                <img
                    class="brand-logo"
                    src="<?= e(url('/assets/img/hizligelio-logo.png')) ?>"
                    alt="<?= e(app_config('name')) ?>"
                    width="160"
                    height="46"
                >
            </a>

            <?php if (!$isPanel): ?>
                <div class="location-menu<?= $isMusteri ? ' location-menu--auth' : '' ?>" id="locationMenu">
                    <button
                        type="button"
                        class="location-chip<?= $guestKonumAktif ? ' location-chip--guest' : '' ?>"
                        id="locationChip"
                        <?php if ($isMusteri): ?>
                            aria-expanded="false"
                            aria-controls="locationPanel"
                            data-location-toggle
                        <?php elseif ($guestKonumAktif): ?>
                            data-guest-location
                            data-konum-api="<?= e(url('/api/konum.php')) ?>"
                            data-require-auth
                            data-auth-message="Adres kaydetmek ve teslimat için üye girişi yapmalısın."
                        <?php else: ?>
                            data-require-auth
                            data-auth-message="Adres kaydetmek için üye girişi yapmalısın."
                        <?php endif; ?>
                    >
                        <span class="location-chip__icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M12 22s7-7.2 7-12a7 7 0 1 0-14 0c0 4.8 7 12 7 12Z" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="10" r="2.5" stroke="currentColor" stroke-width="1.8"/></svg>
                        </span>
                        <span class="location-chip__text">
                            <small>Teslimat adresi</small>
                            <strong id="locationChipLabel"><?= e(mb_strimwidth($adresMetin, 0, 48, '…', 'UTF-8')) ?></strong>
                        </span>
                    </button>

                    <?php if ($isMusteri): ?>
                        <div class="location-panel" id="locationPanel" hidden role="dialog" aria-label="Teslimat adresleri">
                            <div class="location-panel__head">
                                <strong>Adreslerim</strong>
                                <button type="button" class="location-panel__close" data-location-close aria-label="Kapat">×</button>
                            </div>

                            <?php if (!$headerAdresler): ?>
                                <p class="location-panel__empty">Henüz kayıtlı adresin yok.</p>
                            <?php else: ?>
                                <ul class="location-panel__list">
                                    <?php foreach ($headerAdresler as $adres): ?>
                                        <?php
                                        $isDefault = (int) ($adres['varsayilan'] ?? 0) === 1;
                                        $adresSatir = format_adres(
                                            $adres['il'] ?? null,
                                            $adres['ilce'] ?? null,
                                            $adres['mahalle'] ?? null,
                                            $adres['adres_detay'] ?? null
                                        );
                                        ?>
                                        <li>
                                            <?php if ($isDefault): ?>
                                                <div class="location-panel__item is-active" aria-current="true">
                                                    <span class="location-panel__item-title">
                                                        <?= e((string) $adres['takma_ad']) ?>
                                                        <em>Varsayılan</em>
                                                    </span>
                                                    <span class="location-panel__item-text"><?= e($adresSatir) ?></span>
                                                </div>
                                            <?php else: ?>
                                                <form method="post" action="<?= e(url('/pages/musteri/adres_islem.php')) ?>">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="return_to" value="<?= e($headerReturnTo) ?>">
                                                    <input type="hidden" name="action" value="varsayilan">
                                                    <input type="hidden" name="header_pick" value="1">
                                                    <input type="hidden" name="id" value="<?= (int) $adres['id'] ?>">
                                                    <button type="submit" class="location-panel__item">
                                                        <span class="location-panel__item-title"><?= e((string) $adres['takma_ad']) ?></span>
                                                        <span class="location-panel__item-text"><?= e($adresSatir) ?></span>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>

                            <button
                                type="button"
                                class="location-panel__manage"
                                data-settings-open
                                data-settings-tab="adresler"
                                data-location-close
                            >
                                Adres ekle / yönet
                            </button>
                        </div>
                        <div class="location-panel__backdrop" id="locationPanelBackdrop" hidden data-location-close></div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <?php if (!$isPanel): ?>
            <?php
            $headerIsletmeId = (int) ($headerSearchIsletmeId ?? 0);
            $headerSearchInStore = $headerIsletmeId > 0;
            $headerSearchAction = $headerSearchInStore
                ? url('/pages/musteri/isletme.php')
                : url('/pages/musteri/index.php');
            $headerSearchPlaceholder = $headerSearchInStore
                ? 'Bu işletmede ürün ara'
                : 'Ürün veya kategori ara';
            ?>
            <form class="header-search" method="get" action="<?= e($headerSearchAction) ?>" role="search">
                <?php if ($headerSearchInStore): ?>
                    <input type="hidden" name="id" value="<?= $headerIsletmeId ?>">
                    <?php if (!empty($_GET['kampanya'])): ?>
                        <input type="hidden" name="kampanya" value="<?= (int) $_GET['kampanya'] ?>">
                    <?php endif; ?>
                <?php else: ?>
                    <?php if (!empty($_GET['kategori'])): ?>
                        <input type="hidden" name="kategori" value="<?= (int) $_GET['kategori'] ?>">
                    <?php endif; ?>
                    <?php if (!empty($_GET['siralama'])): ?>
                        <input type="hidden" name="siralama" value="<?= e((string) $_GET['siralama']) ?>">
                    <?php endif; ?>
                <?php endif; ?>
                <div class="header-search__field">
                    <span class="header-search__icon" aria-hidden="true">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="1.8"/><path d="M20 20l-3.5-3.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                    </span>
                    <input
                        type="search"
                        name="q"
                        value="<?= e($q) ?>"
                        placeholder="<?= e($headerSearchPlaceholder) ?>"
                        aria-label="<?= e($headerSearchPlaceholder) ?>"
                        enterkeyhint="search"
                    >
                </div>
                <button type="submit" class="header-search__btn">Ara</button>
            </form>
        <?php endif; ?>

        <nav class="nav">
            <?php if ($isIsletme): ?>
                <a class="btn btn-ghost btn-sm" href="<?= e(url('/pages/isletme/index.php')) ?>">Panele dön</a>
                <span class="nav-user"><?= e($user['ad'] ?? '') ?></span>
                <a class="btn btn-ghost" href="<?= e(url('/pages/auth/cikis.php')) ?>">Çıkış</a>
            <?php elseif ($isMusteri): ?>
                <?php if ($sepetDolu): ?>
                    <a class="cart-btn" href="<?= e(url('/pages/musteri/sepet.php')) ?>" aria-label="Sepet" data-cart-link>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 6h2.2l1.3 10.2a2 2 0 0 0 2 1.8h7.8a2 2 0 0 0 2-1.7L21 8H7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><circle cx="10" cy="20" r="1.3" fill="currentColor"/><circle cx="17" cy="20" r="1.3" fill="currentColor"/></svg>
                        <span class="cart-btn__count"><?= cart_count() ?></span>
                    </a>
                <?php else: ?>
                    <button
                        type="button"
                        class="cart-btn"
                        data-empty-guard
                        data-empty-message="Sepetiniz boştur."
                        data-cart-url="<?= e(url('/pages/musteri/sepet.php')) ?>"
                        aria-label="Sepet"
                    >
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 6h2.2l1.3 10.2a2 2 0 0 0 2 1.8h7.8a2 2 0 0 0 2-1.7L21 8H7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><circle cx="10" cy="20" r="1.3" fill="currentColor"/><circle cx="17" cy="20" r="1.3" fill="currentColor"/></svg>
                    </button>
                <?php endif; ?>
                <div class="profile-menu">
                    <button type="button" class="profile-btn" id="profileMenuBtn" aria-haspopup="true" aria-expanded="false" aria-label="Profil menüsü">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="8" r="3.2" stroke="currentColor" stroke-width="1.8"/><path d="M5 19.2c1.6-3.2 4-4.8 7-4.8s5.4 1.6 7 4.8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                    </button>
                    <div class="profile-menu__dropdown" id="profileMenuDropdown" hidden>
                        <div class="profile-menu__head">
                            <strong><?= e($user['ad']) ?></strong>
                            <small><?= e($user['email']) ?></small>
                        </div>
                        <?php if ($musteriSiparisSayisi > 0): ?>
                            <a href="<?= e(url('/pages/musteri/siparislerim.php')) ?>">Siparişlerim</a>
                        <?php else: ?>
                            <button type="button" class="profile-menu__action" data-empty-guard data-empty-message="Siparişiniz yoktur.">Siparişlerim</button>
                        <?php endif; ?>
                        <?php if ($sepetDolu): ?>
                            <a href="<?= e(url('/pages/musteri/sepet.php')) ?>">Sepetim</a>
                        <?php else: ?>
                            <button type="button" class="profile-menu__action" data-empty-guard data-empty-message="Sepetiniz boştur.">Sepetim</button>
                        <?php endif; ?>
                        <button type="button" class="profile-menu__action" data-settings-open>Ayarlar</button>
                        <a href="<?= e(url('/pages/auth/cikis.php')) ?>">Çıkış yap</a>
                    </div>
                </div>
            <?php else: ?>
                <button type="button" class="btn btn-outline" data-auth-open="login">Giriş Yap</button>
                <a class="btn btn-primary btn-isletme-cta" href="<?= e(url('/pages/auth/isletme_kayit.php')) ?>">
                    <span class="btn-full">Hızlı Gelio İşletmesi Olmak İçin Kayıt Ol</span>
                    <span class="btn-short">İşletme Ol</span>
                </a>
                <button
                    type="button"
                    class="cart-btn"
                    data-require-auth
                    data-auth-message="Sepete gitmek için üye girişi yapmalısın."
                    aria-label="Sepet"
                >
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 6h2.2l1.3 10.2a2 2 0 0 0 2 1.8h7.8a2 2 0 0 0 2-1.7L21 8H7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><circle cx="10" cy="20" r="1.3" fill="currentColor"/><circle cx="17" cy="20" r="1.3" fill="currentColor"/></svg>
                </button>
            <?php endif; ?>
        </nav>
    </div>
</header>

<main class="site-main">
    <?php if ($flash): ?>
        <div
            class="toast-notify toast-notify--<?= e($flash['type']) ?>"
            id="toastNotify"
            role="status"
            aria-live="polite"
        >
            <div class="toast-notify__body">
                <?php if (($flash['type'] ?? '') === 'success'): ?>
                    <span class="toast-notify__icon" aria-hidden="true">✓</span>
                <?php elseif (($flash['type'] ?? '') === 'error'): ?>
                    <span class="toast-notify__icon" aria-hidden="true">!</span>
                <?php else: ?>
                    <span class="toast-notify__icon" aria-hidden="true">i</span>
                <?php endif; ?>
                <p class="toast-notify__text"><?= e($flash['message']) ?></p>
            </div>
            <button type="button" class="toast-notify__close" data-toast-close aria-label="Kapat">×</button>
        </div>
    <?php endif; ?>
    <div class="container">

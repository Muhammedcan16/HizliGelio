<?php

declare(strict_types=1);

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function role_home(string $rol): string
{
    return match ($rol) {
        'yonetici' => '/pages/yonetim/index.php',
        'isletme' => '/pages/isletme/index.php',
        default => '/pages/musteri/index.php',
    };
}

function role_login_path(string $rol): string
{
    return match ($rol) {
        'yonetici' => '/pages/yonetim/giris.php',
        'isletme' => '/pages/musteri/index.php?auth=login',
        default => '/pages/musteri/index.php?auth=login',
    };
}

function require_login(string $rol = ''): void
{
    $user = current_user();
    if (!$user) {
        flash('error', 'Devam etmek için giriş yapmalısınız.');
        if ($rol === 'yonetici') {
            redirect('/pages/yonetim/giris.php');
        }
        redirect('/pages/musteri/index.php?auth=login');
    }

    if ($rol !== '' && ($user['rol'] ?? '') !== $rol) {
        if ($rol === 'musteri' && ($user['rol'] ?? '') === 'yonetici' && yonetim_site_onizlemesi()) {
            flash('error', 'Bu işlem müşteri hesabı ister. Önizlemede yönetim oturumun açık kalır.');
            redirect('/pages/musteri/index.php');
        }
        flash('error', 'Bu sayfaya erişim yetkiniz yok.');
        redirect(role_home((string) ($user['rol'] ?? 'musteri')));
    }
}

function login_user(array $user): void
{
    $_SESSION['user'] = [
        'id' => (int) $user['id'],
        'ad' => $user['ad'],
        'email' => $user['email'],
        'rol' => $user['rol'],
        'telefon' => $user['telefon'] ?? null,
        'adres' => $user['adres'] ?? null,
        'il' => $user['il'] ?? null,
        'ilce' => $user['ilce'] ?? null,
        'mahalle' => $user['mahalle'] ?? null,
    ];
    // Her panele girişte borç uyarısı bir kez gösterilsin
    unset($_SESSION['isletme_borc_uyari_gosterildi']);
}

function logout_user(): void
{
    unset(
        $_SESSION['user'],
        $_SESSION['cart'],
        $_SESSION['cart_isletme_id'],
        $_SESSION['aktif_kupon'],
        $_SESSION['isletme_borc_uyari_gosterildi']
    );
}

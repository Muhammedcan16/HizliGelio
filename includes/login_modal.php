<?php

declare(strict_types=1);

if (is_logged_in()) {
    return;
}

$modalReturnTo = safe_return_to(
    $_SERVER['REQUEST_URI'] ?? '/pages/musteri/index.php',
    '/pages/musteri/index.php'
);
$base = rtrim((string) app_config('base_url', ''), '/');
if ($base !== '' && str_starts_with($modalReturnTo, $base)) {
    $modalReturnTo = substr($modalReturnTo, strlen($base)) ?: '/';
}
$modalReturnTo = safe_return_to($modalReturnTo);

$iller = location_iller();
?>
<div class="auth-modal" id="authModal" hidden aria-hidden="true" data-lokasyon-api="<?= e(url('/api/lokasyon.php')) ?>">
    <div class="auth-modal__backdrop" data-auth-close></div>
    <div class="auth-modal__dialog auth-modal__dialog--auth" role="dialog" aria-modal="true" aria-labelledby="authModalTitle">
        <button type="button" class="auth-modal__close" data-auth-close aria-label="Kapat">&times;</button>

        <div class="auth-panel" data-auth-panel="login">
            <div class="auth-modal__head">
                <p class="auth-modal__eyebrow">HızlıGelio</p>
                <h2 id="authModalTitle">Giriş yap</h2>
                <p class="muted" id="authModalMessage">Müşteri veya işletme hesabınla devam et.</p>
            </div>

            <form method="post" action="<?= e(url('/pages/auth/giris.php')) ?>" class="auth-modal__form" data-auth-form="login" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="return_to" value="<?= e($modalReturnTo) ?>">
                <input type="hidden" name="from_modal" value="1">

                <div class="auth-field">
                    <label class="auth-field__label" for="modal_email">E-posta</label>
                    <div class="auth-field__control">
                        <span class="auth-field__icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M4 7.5A2.5 2.5 0 0 1 6.5 5h11A2.5 2.5 0 0 1 20 7.5v9a2.5 2.5 0 0 1-2.5 2.5h-11A2.5 2.5 0 0 1 4 16.5v-9Z" stroke="currentColor" stroke-width="1.7"/><path d="m5.5 8 6.5 5 6.5-5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </span>
                        <input
                            type="email"
                            id="modal_email"
                            name="email"
                            class="auth-field__input"
                            required
                            autocomplete="email"
                            inputmode="email"
                            placeholder="ornek@mail.com"
                        >
                    </div>
                    <p class="auth-field__error" data-field-error hidden></p>
                </div>

                <div class="auth-field">
                    <label class="auth-field__label" for="modal_telefon">Telefon</label>
                    <div class="auth-field__control">
                        <span class="auth-field__icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M8.2 4.8c.4-.4 1-.5 1.5-.3l2.2.9c.6.2 1 .8.9 1.4l-.3 2.1c-.1.5-.4.9-.9 1.1l-1.2.5c1.2 2.3 3.1 4.1 5.4 5.3l.5-1.1c.2-.5.6-.8 1.1-.9l2.1-.3c.6-.1 1.2.3 1.4.9l.9 2.2c.2.5.1 1.1-.3 1.5l-1.1 1.1c-.4.4-1 .6-1.6.5C11.4 19.8 4.2 12.6 3.3 5.9c-.1-.6.1-1.2.5-1.6l1.1-1.1Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/></svg>
                        </span>
                        <input
                            type="tel"
                            id="modal_telefon"
                            name="telefon"
                            class="auth-field__input"
                            required
                            autocomplete="tel"
                            inputmode="numeric"
                            placeholder="05xxxxxxxxx"
                            maxlength="11"
                            pattern="05[0-9]{9}"
                            title="11 rakam, 05 ile başlamalı"
                        >
                    </div>
                    <p class="auth-field__error" data-field-error hidden></p>
                </div>

                <div class="auth-field">
                    <label class="auth-field__label" for="modal_sifre">Şifre</label>
                    <div class="auth-field__control">
                        <span class="auth-field__icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><rect x="5" y="10" width="14" height="10" rx="2" stroke="currentColor" stroke-width="1.7"/><path d="M8 10V8a4 4 0 1 1 8 0v2" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
                        </span>
                        <input type="password" id="modal_sifre" name="sifre" class="auth-field__input" required autocomplete="current-password" placeholder="••••••••" minlength="6">
                        <button type="button" class="auth-field__toggle" data-toggle-password="modal_sifre" aria-label="Şifreyi göster">Göster</button>
                    </div>
                </div>

                <button class="btn btn-primary btn-block auth-submit" type="submit">Giriş yap</button>
            </form>

            <p class="muted auth-modal__footer">
                Hesabın yok mu?
                <button type="button" class="link-btn" data-auth-switch="register"><strong>Üye ol</strong></button>
            </p>
            <p class="muted auth-modal__hint">E-posta, telefon ve şifre aynı hesaba ait olmalı. Demo: musteri@hizligelio.test · 05551112233 · 123456</p>
        </div>

        <div class="auth-panel" data-auth-panel="register" hidden>
            <div class="auth-modal__head">
                <p class="auth-modal__eyebrow">HızlıGelio</p>
                <h2>Üye ol</h2>
                <p class="muted">Sipariş vermek için hesabını oluştur.</p>
            </div>

            <form method="post" action="<?= e(url('/pages/auth/kayit.php')) ?>" class="auth-modal__form auth-modal__form--register" data-auth-form="register" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="return_to" value="<?= e($modalReturnTo) ?>">
                <input type="hidden" name="from_modal" value="1">

                <div class="auth-field">
                    <label class="auth-field__label" for="reg_ad">İsim soyisim</label>
                    <div class="auth-field__control">
                        <span class="auth-field__icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="8" r="3.5" stroke="currentColor" stroke-width="1.7"/><path d="M5.5 19.5c1.8-3.2 4.1-4.5 6.5-4.5s4.7 1.3 6.5 4.5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
                        </span>
                        <input type="text" id="reg_ad" name="ad" class="auth-field__input" required autocomplete="name" placeholder="Adın Soyadın" maxlength="100">
                    </div>
                </div>

                <div class="auth-field">
                    <label class="auth-field__label" for="reg_email">E-posta</label>
                    <div class="auth-field__control">
                        <span class="auth-field__icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M4 7.5A2.5 2.5 0 0 1 6.5 5h11A2.5 2.5 0 0 1 20 7.5v9a2.5 2.5 0 0 1-2.5 2.5h-11A2.5 2.5 0 0 1 4 16.5v-9Z" stroke="currentColor" stroke-width="1.7"/><path d="m5.5 8 6.5 5 6.5-5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </span>
                        <input type="email" id="reg_email" name="email" class="auth-field__input" required autocomplete="email" inputmode="email" placeholder="ornek@mail.com">
                    </div>
                    <p class="auth-field__error" data-field-error hidden></p>
                </div>

                <div class="auth-field">
                    <label class="auth-field__label" for="reg_telefon">Telefon</label>
                    <div class="auth-field__control">
                        <span class="auth-field__icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M8.2 4.8c.4-.4 1-.5 1.5-.3l2.2.9c.6.2 1 .8.9 1.4l-.3 2.1c-.1.5-.4.9-.9 1.1l-1.2.5c1.2 2.3 3.1 4.1 5.4 5.3l.5-1.1c.2-.5.6-.8 1.1-.9l2.1-.3c.6-.1 1.2.3 1.4.9l.9 2.2c.2.5.1 1.1-.3 1.5l-1.1 1.1c-.4.4-1 .6-1.6.5C11.4 19.8 4.2 12.6 3.3 5.9c-.1-.6.1-1.2.5-1.6l1.1-1.1Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/></svg>
                        </span>
                        <input type="tel" id="reg_telefon" name="telefon" class="auth-field__input" required autocomplete="tel" inputmode="numeric" placeholder="05xxxxxxxxx" maxlength="11" pattern="05[0-9]{9}" title="11 rakam, 05 ile başlamalı">
                    </div>
                    <p class="auth-field__error" data-field-error hidden></p>
                </div>

                <div class="auth-field">
                    <label class="auth-field__label" for="reg_sifre">Şifre</label>
                    <div class="auth-field__control">
                        <span class="auth-field__icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><rect x="5" y="10" width="14" height="10" rx="2" stroke="currentColor" stroke-width="1.7"/><path d="M8 10V8a4 4 0 1 1 8 0v2" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
                        </span>
                        <input type="password" id="reg_sifre" name="sifre" class="auth-field__input" required autocomplete="new-password" placeholder="En az 6 karakter" minlength="6">
                        <button type="button" class="auth-field__toggle" data-toggle-password="reg_sifre" aria-label="Şifreyi göster">Göster</button>
                    </div>
                </div>

                <div class="auth-field">
                    <label class="auth-field__label" for="reg_sifre2">Şifre tekrar</label>
                    <div class="auth-field__control">
                        <span class="auth-field__icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><rect x="5" y="10" width="14" height="10" rx="2" stroke="currentColor" stroke-width="1.7"/><path d="M8 10V8a4 4 0 1 1 8 0v2" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
                        </span>
                        <input type="password" id="reg_sifre2" name="sifre2" class="auth-field__input" required autocomplete="new-password" placeholder="Şifreni tekrar yaz" minlength="6">
                    </div>
                </div>

                <details class="auth-address-details">
                    <summary>Teslimat adresi (isteğe bağlı şimdi)</summary>
                    <div class="form-grid form-grid--3 loc-pickers" style="margin-top:0.85rem">
                        <?php
                        render_location_picker('il', 'İl', 'İl seçin', $iller, '', false, false);
                        render_location_picker('ilce', 'İlçe', 'İlçe seçin', [], '', true, false);
                        render_location_picker('mahalle', 'Mahalle', 'Mahalle seçin', [], '', true, false);
                        ?>
                    </div>
                    <div class="auth-field" style="margin-top:0.75rem">
                        <label class="auth-field__label" for="reg_adres">Adres detayı</label>
                        <textarea id="reg_adres" name="adres" class="auth-field__textarea" rows="2" placeholder="Cadde, sokak, bina no..."></textarea>
                    </div>
                </details>

                <button class="btn btn-primary btn-block auth-submit" type="submit">Üye ol</button>
            </form>

            <p class="muted auth-modal__footer">
                Zaten hesabın var mı?
                <button type="button" class="link-btn" data-auth-switch="login"><strong>Giriş yap</strong></button>
            </p>
            <p class="muted auth-modal__hint">
                İşletme misin?
                <a href="<?= e(url('/pages/auth/isletme_kayit.php')) ?>"><strong>İşletme kaydı</strong></a>
            </p>
        </div>

        <?php
        $otpPending = otp_pending();
        $otpKanal = (string) ($otpPending['kanal'] ?? 'email');
        $otpMask = $otpPending
            ? otp_mask_target($otpKanal, (string) $otpPending['hedef'])
            : '';
        ?>
        <div class="auth-panel" data-auth-panel="verify" hidden>
            <div class="auth-modal__head">
                <p class="auth-modal__eyebrow">Doğrulama</p>
                <h2>Kodu gir</h2>
                <p class="muted" id="otpModalMessage">
                    <?php if ($otpPending): ?>
                        Kod e-posta ile
                        <strong><?= e($otpMask) ?></strong> adresine gönderildi.
                    <?php else: ?>
                        Sana gelen 6 haneli doğrulama kodunu yaz.
                    <?php endif; ?>
                </p>
            </div>

            <form method="post" action="<?= e(url('/pages/auth/otp_dogrula.php')) ?>" class="auth-modal__form" data-auth-form="verify">
                <?= csrf_field() ?>
                <input type="hidden" name="return_to" value="<?= e($modalReturnTo) ?>">
                <input type="hidden" name="from_modal" value="1">
                <input type="hidden" name="action" value="verify">
                <input type="hidden" name="otp_id" value="<?= (int) ($otpPending['otp_id'] ?? 0) ?>">

                <div class="auth-field">
                    <label class="auth-field__label" for="modal_otp">Doğrulama kodu</label>
                    <div class="auth-field__control auth-field__control--otp">
                        <input
                            type="text"
                            id="modal_otp"
                            name="otp_kod"
                            class="auth-field__input auth-field__input--otp"
                            required
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            maxlength="6"
                            pattern="[0-9]{6}"
                            placeholder="••••••"
                        >
                    </div>
                    <p class="auth-field__hint">Kod 5 dakika geçerlidir.</p>
                </div>

                <button class="btn btn-primary btn-block auth-submit" type="submit">Onayla ve giriş yap</button>
            </form>

            <form method="post" action="<?= e(url('/pages/auth/otp_dogrula.php')) ?>" class="auth-resend-form">
                <?= csrf_field() ?>
                <input type="hidden" name="return_to" value="<?= e($modalReturnTo) ?>">
                <input type="hidden" name="from_modal" value="1">
                <input type="hidden" name="action" value="resend">
                <button type="submit" class="link-btn">Kodu yeniden gönder</button>
            </form>

            <p class="muted auth-modal__footer">
                <button type="button" class="link-btn" data-auth-switch="login"><strong>← Girişe dön</strong></button>
            </p>
        </div>
    </div>
</div>

<?php

declare(strict_types=1);

$user = current_user();
if (!$user || ($user['rol'] ?? '') !== 'musteri') {
    return;
}

global $pdo;

$adresler = musteri_adresler($pdo, (int) $user['id']);
$kartlar = musteri_kartlar($pdo, (int) $user['id']);
$iller = location_iller();
$settingsTab = (string) ($_GET['settings_tab'] ?? 'profil');
if (!in_array($settingsTab, ['profil', 'adresler', 'kartlar'], true)) {
    $settingsTab = 'profil';
}
?>
<div
    class="auth-modal settings-modal"
    id="settingsModal"
    hidden
    aria-hidden="true"
    data-base-url="<?= e(rtrim((string) app_config('base_url'), '')) ?>"
    data-active-tab="<?= e($settingsTab) ?>"
>
    <div class="auth-modal__backdrop" data-settings-close></div>
    <div class="auth-modal__dialog auth-modal__dialog--xl settings-modal__sheet" role="dialog" aria-modal="true" aria-labelledby="settingsModalTitle">
        <div class="settings-modal__top">
            <button type="button" class="auth-modal__close" data-settings-close aria-label="Kapat">&times;</button>
            <div class="settings-modal__grab" aria-hidden="true"></div>
            <h2 id="settingsModalTitle">Ayarlar</h2>
            <p class="muted settings-modal__lead">Profil, adres ve kayıtlı kartlarını buradan yönet.</p>

            <div class="settings-tabs" role="tablist" aria-label="Ayar sekmeleri">
                <button type="button" class="settings-tab<?= $settingsTab === 'profil' ? ' is-active' : '' ?>" data-settings-tab-btn="profil" role="tab" aria-selected="<?= $settingsTab === 'profil' ? 'true' : 'false' ?>">Profil</button>
                <button type="button" class="settings-tab<?= $settingsTab === 'adresler' ? ' is-active' : '' ?>" data-settings-tab-btn="adresler" role="tab" aria-selected="<?= $settingsTab === 'adresler' ? 'true' : 'false' ?>">Adresler</button>
                <button type="button" class="settings-tab<?= $settingsTab === 'kartlar' ? ' is-active' : '' ?>" data-settings-tab-btn="kartlar" role="tab" aria-selected="<?= $settingsTab === 'kartlar' ? 'true' : 'false' ?>">Kartlar</button>
            </div>
        </div>

        <div class="settings-modal__body">
        <div class="settings-panel" data-settings-panel="profil" <?= $settingsTab !== 'profil' ? 'hidden' : '' ?>>
            <form method="post" action="<?= e(url('/pages/musteri/ayarlar_guncelle.php')) ?>" class="auth-modal__form">
                <?= csrf_field() ?>
                <input type="hidden" name="return_to" class="settings-return-to" value="">
                <input type="hidden" name="settings_tab" value="profil">

                <div class="form-group">
                    <label for="settings_ad">Ad soyad</label>
                    <input type="text" id="settings_ad" name="ad" required value="<?= e((string) ($user['ad'] ?? '')) ?>">
                </div>

                <div class="form-grid form-grid--2">
                    <div class="form-group">
                        <label for="settings_email">E-posta</label>
                        <input type="email" id="settings_email" name="email" required autocomplete="email" value="<?= e((string) ($user['email'] ?? '')) ?>">
                    </div>
                    <div class="form-group">
                        <label for="settings_telefon">Telefon</label>
                        <input type="tel" id="settings_telefon" name="telefon" required autocomplete="tel" inputmode="numeric" placeholder="05xxxxxxxxx" value="<?= e((string) ($user['telefon'] ?? '')) ?>">
                    </div>
                </div>
                <p class="muted" style="margin-top:-0.35rem;margin-bottom:0.85rem;font-size:0.85rem">
                    Girişte e-posta, telefon ve şifre birlikte eşleşir. Bunları değiştirmek için mevcut şifreni yaz.
                </p>

                <h3 class="form-section-title">Şifre değiştir</h3>
                <p class="muted" style="margin-top:-0.35rem;margin-bottom:0.75rem;font-size:0.85rem">
                    Değiştirmek istemiyorsan şifre alanlarını boş bırak.
                </p>
                <div class="form-group">
                    <label for="settings_mevcut_sifre">Mevcut şifre</label>
                    <input type="password" id="settings_mevcut_sifre" name="mevcut_sifre" autocomplete="current-password">
                </div>
                <div class="form-grid form-grid--2">
                    <div class="form-group">
                        <label for="settings_yeni_sifre">Yeni şifre</label>
                        <input type="password" id="settings_yeni_sifre" name="yeni_sifre" autocomplete="new-password">
                    </div>
                    <div class="form-group">
                        <label for="settings_yeni_sifre2">Yeni şifre tekrar</label>
                        <input type="password" id="settings_yeni_sifre2" name="yeni_sifre2" autocomplete="new-password">
                    </div>
                </div>

                <button class="btn btn-primary btn-block" type="submit">Profili kaydet</button>
            </form>
        </div>

        <div class="settings-panel" data-settings-panel="adresler" <?= $settingsTab !== 'adresler' ? 'hidden' : '' ?>>
            <?php if (!$adresler): ?>
                <div class="settings-empty">
                    <p class="muted">Henüz kayıtlı adresin yok. Aşağıdan ekleyebilirsin.</p>
                </div>
            <?php else: ?>
                <div class="settings-list">
                    <?php foreach ($adresler as $adres): ?>
                        <?php $isDefault = (int) ($adres['varsayilan'] ?? 0) === 1; ?>
                        <article class="settings-item settings-item--adres">
                            <div class="settings-item__head settings-item__head--adres">
                                <div class="settings-item__title">
                                    <strong><?= e($adres['takma_ad']) ?></strong>
                                    <?php if ($isDefault): ?>
                                        <span class="settings-badge">Varsayılan</span>
                                    <?php else: ?>
                                        <form method="post" action="<?= e(url('/pages/musteri/adres_islem.php')) ?>" class="settings-item__inline-form">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="return_to" class="settings-return-to" value="">
                                            <input type="hidden" name="action" value="varsayilan">
                                            <input type="hidden" name="id" value="<?= (int) $adres['id'] ?>">
                                            <button class="btn btn-ghost btn-sm settings-item__default-btn" type="submit">Varsayılan yap</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                                <form method="post" action="<?= e(url('/pages/musteri/adres_islem.php')) ?>" class="settings-item__delete-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="return_to" class="settings-return-to" value="">
                                    <input type="hidden" name="action" value="sil">
                                    <input type="hidden" name="id" value="<?= (int) $adres['id'] ?>">
                                    <button class="btn btn-danger btn-sm" type="submit" data-confirm="Bu adres silinsin mi?">Sil</button>
                                </form>
                            </div>
                            <p class="settings-item__adres muted">
                                <?= e(format_adres($adres['il'], $adres['ilce'], $adres['mahalle'], $adres['adres_detay'])) ?>
                            </p>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form
                method="post"
                action="<?= e(url('/pages/musteri/adres_islem.php')) ?>"
                class="auth-modal__form settings-subform"
                data-lokasyon-api="<?= e(url('/api/lokasyon.php')) ?>"
            >
                <?= csrf_field() ?>
                <input type="hidden" name="return_to" class="settings-return-to" value="">
                <input type="hidden" name="action" value="ekle">
                <h3 class="form-section-title">Yeni adres ekle</h3>
                <div class="form-group">
                    <label for="adres_takma_ad">Takma ad</label>
                    <input type="text" id="adres_takma_ad" name="takma_ad" required maxlength="80" placeholder="Ev, İş, Annem…">
                </div>
                <div class="form-grid form-grid--3 loc-pickers">
                    <?php
                    render_location_picker('il', 'İl', 'İl seçin', $iller, '', false, true, 'settings_new');
                    render_location_picker('ilce', 'İlçe', 'İlçe seçin', [], '', true, true, 'settings_new');
                    render_location_picker('mahalle', 'Mahalle', 'Mahalle seçin', [], '', true, true, 'settings_new');
                    ?>
                </div>
                <div class="form-group">
                    <label for="adres_detay_new">Adres detayı</label>
                    <textarea id="adres_detay_new" name="adres_detay" rows="2" required placeholder="Cadde, sokak, bina no..."></textarea>
                </div>
                <label class="check-inline">
                    <input type="checkbox" name="varsayilan" value="1" <?= !$adresler ? 'checked' : '' ?>>
                    Varsayılan adres yap
                </label>
                <button class="btn btn-primary btn-block" type="submit" style="margin-top:0.85rem">Adres kaydet</button>
            </form>
        </div>

        <div class="settings-panel" data-settings-panel="kartlar" <?= $settingsTab !== 'kartlar' ? 'hidden' : '' ?>>
            <p class="muted" style="margin-top:0">
                Kartları sipariş sırasında kaydedebilirsin. Güvenlik için CVV ve tam kart numarası saklanmaz; yalnızca son 4 hane tutulur.
            </p>
            <?php if (!$kartlar): ?>
                <div class="settings-empty">
                    <p class="muted">Kayıtlı kartın yok. Sepette ödeme yaparken “Kartı kaydet” seçeneğini kullan.</p>
                </div>
            <?php else: ?>
                <div class="settings-list">
                    <?php foreach ($kartlar as $kart): ?>
                        <article class="settings-item settings-item--card">
                            <div class="settings-item__head settings-item__head--adres">
                                <div class="settings-item__title">
                                    <strong><?= e($kart['takma_ad']) ?></strong>
                                    <span class="settings-badge settings-badge--card"><?= e(card_brand_label((string) $kart['marka'])) ?></span>
                                </div>
                                <form method="post" action="<?= e(url('/pages/musteri/kart_sil.php')) ?>" class="settings-item__delete-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="return_to" class="settings-return-to" value="">
                                    <input type="hidden" name="id" value="<?= (int) $kart['id'] ?>">
                                    <button class="btn btn-danger btn-sm" type="submit" data-confirm="Bu kart silinsin mi?">Sil</button>
                                </form>
                            </div>
                            <p class="card-mask">•••• •••• •••• <?= e($kart['son4']) ?></p>
                            <p class="muted settings-item__adres">
                                <?= e($kart['kart_sahibi']) ?>
                                · <?= sprintf('%02d', (int) $kart['son_kullanma_ay']) ?>/<?= e(substr((string) $kart['son_kullanma_yil'], -2)) ?>
                            </p>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        </div>
    </div>
</div>

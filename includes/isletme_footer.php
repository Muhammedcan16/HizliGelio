<?php

declare(strict_types=1);
?>
        </div>
    </main>
</div>

<?php if (!empty($panelBorcUyari)): ?>
<div
    class="crm-modal crm-borc-uyari<?= ($panelBorcUyari['seviye'] ?? '') === 'hard' ? ' crm-borc-uyari--hard' : '' ?>"
    id="crmBorcUyariModal"
    role="alertdialog"
    aria-modal="true"
    aria-labelledby="crmBorcUyariTitle"
    aria-describedby="crmBorcUyariText"
>
    <div class="crm-modal__backdrop" data-borc-uyari-close></div>
    <div class="crm-modal__dialog crm-modal__dialog--sm crm-borc-uyari__dialog">
        <div class="crm-modal__head">
            <h2 id="crmBorcUyariTitle"><?= e((string) $panelBorcUyari['baslik']) ?></h2>
            <button type="button" class="crm-modal__x" data-borc-uyari-close aria-label="Kapat">×</button>
        </div>
        <div class="crm-modal__body crm-borc-uyari__body">
            <p id="crmBorcUyariText"><?= e((string) $panelBorcUyari['mesaj']) ?></p>
            <p class="crm-borc-uyari__amount">
                <small>Vadesi geçmiş borç</small>
                <strong><?= e(money((float) $panelBorcUyari['tutar'])) ?></strong>
            </p>
        </div>
        <div class="crm-modal__foot crm-borc-uyari__foot">
            <button type="button" class="btn btn-ghost" data-borc-uyari-close>Daha sonra</button>
            <a class="btn btn-primary" href="<?= e(url('/pages/isletme/platform_odeme.php')) ?>">Platform ödemeye git</a>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($panelIsletmeId) && !empty($panelIsletme)): ?>
<div class="crm-vitrin-modal" id="crmVitrinModal" hidden>
    <div class="crm-vitrin-modal__backdrop" data-vitrin-close></div>
    <div class="crm-vitrin-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="crmVitrinTitle">
        <div class="crm-vitrin-modal__head">
            <div>
                <h2 id="crmVitrinTitle">İşletme vitrini</h2>
                <small><?= e($panelIsletmeAdi ?? 'İşletme') ?> · müşteri görünümü</small>
            </div>
            <button type="button" class="crm-vitrin-modal__x" data-vitrin-close aria-label="Kapat">×</button>
        </div>
        <div class="crm-vitrin-modal__frame-wrap">
            <iframe
                id="crmVitrinFrame"
                class="crm-vitrin-modal__frame"
                title="İşletme vitrin önizleme"
                src="about:blank"
            ></iframe>
        </div>
    </div>
</div>

<div class="crm-modal" id="crmAyarlarModal" <?= !empty($panelOpenAyarlar) ? '' : 'hidden' ?>>
    <div class="crm-modal__backdrop" data-ayarlar-close></div>
    <div class="crm-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="crmAyarlarTitle">
        <div class="crm-modal__head">
            <h2 id="crmAyarlarTitle">İşletme ayarları</h2>
            <button type="button" class="crm-modal__x" data-ayarlar-close aria-label="Kapat">×</button>
        </div>
        <form
            method="post"
            enctype="multipart/form-data"
            action="<?= e(url('/pages/isletme/ayarlar_guncelle.php')) ?>"
            class="crm-form crm-modal__body"
            data-lokasyon-api="<?= e(url('/api/lokasyon.php')) ?>"
        >
            <?= csrf_field() ?>
            <input type="hidden" name="return_to" value="<?= e($panelReturnPath) ?>">

            <section class="crm-ayarlar-bolum">
                <header class="crm-ayarlar-bolum__head">
                    <span class="crm-ayarlar-bolum__no">1</span>
                    <div>
                        <h3>Profil ve şifre</h3>
                        <p>Logo, açıklama ve hesap şifresi</p>
                    </div>
                </header>
                <div class="crm-ayarlar-bolum__body">
                    <div class="crm-ayarlar-logo">
                        <img
                            src="<?= e(isletme_logo_url((int) $panelIsletmeId, $panelIsletme['logo'] ?? null)) ?>"
                            alt="Logo"
                            id="crmLogoPreview"
                        >
                        <div>
                            <div class="form-group" style="margin-bottom:0.55rem">
                                <label for="logo_file">Logo yükle</label>
                                <input class="crm-input crm-input--file" type="file" id="logo_file" name="logo_file" accept="image/jpeg,image/png,image/webp,image/gif">
                            </div>
                            <?php if (!empty($panelIsletme['logo'])): ?>
                                <label class="crm-check">
                                    <input type="checkbox" name="logo_sil" value="1">
                                    Logoyu kaldır
                                </label>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="ayar_aciklama">Açıklama</label>
                        <textarea class="crm-input" id="ayar_aciklama" name="aciklama" rows="3" placeholder="Müşterilerin vitrinde göreceği kısa açıklama"><?= e((string) ($panelIsletme['aciklama'] ?? '')) ?></textarea>
                    </div>

                    <p class="muted crm-ayarlar-bolum__hint">Şifre alanlarını boş bırakırsan şifre değişmez.</p>
                    <div class="form-group">
                        <label for="mevcut_sifre">Mevcut şifre</label>
                        <input class="crm-input" type="password" id="mevcut_sifre" name="mevcut_sifre" autocomplete="current-password">
                    </div>
                    <div class="form-grid form-grid--2">
                        <div class="form-group">
                            <label for="yeni_sifre">Yeni şifre</label>
                            <input class="crm-input" type="password" id="yeni_sifre" name="yeni_sifre" autocomplete="new-password" minlength="6">
                        </div>
                        <div class="form-group">
                            <label for="yeni_sifre2">Yeni şifre tekrar</label>
                            <input class="crm-input" type="password" id="yeni_sifre2" name="yeni_sifre2" autocomplete="new-password" minlength="6">
                        </div>
                    </div>
                </div>
            </section>

            <section class="crm-ayarlar-bolum">
                <header class="crm-ayarlar-bolum__head">
                    <span class="crm-ayarlar-bolum__no">2</span>
                    <div>
                        <h3>Adres</h3>
                        <p>İl, ilçe, mahalle ve harita</p>
                    </div>
                </header>
                <div class="crm-ayarlar-bolum__body">
                    <?php
                    $ayarIl = (string) ($panelIsletme['il'] ?? '');
                    $ayarIlce = (string) ($panelIsletme['ilce'] ?? '');
                    $ayarMahalle = (string) ($panelIsletme['mahalle'] ?? '');
                    $ayarIller = location_iller();
                    $ayarIlceler = $ayarIl !== '' ? location_ilceler($ayarIl) : [];
                    $ayarMahalleler = ($ayarIl !== '' && $ayarIlce !== '')
                        ? location_mahalleler($ayarIl, $ayarIlce)
                        : [];
                    ?>
                    <div class="form-grid form-grid--3 loc-pickers">
                        <?php
                        render_location_picker('il', 'İl', 'İl seçin', $ayarIller, $ayarIl, false, true, 'crm_ayar');
                        render_location_picker('ilce', 'İlçe', 'İlçe seçin', $ayarIlceler, $ayarIlce, $ayarIl === '', true, 'crm_ayar');
                        render_location_picker('mahalle', 'Mahalle', 'Mahalle seçin', $ayarMahalleler, $ayarMahalle, $ayarIlce === '', true, 'crm_ayar');
                        ?>
                    </div>
                    <div class="form-group">
                        <label for="ayar_adres">Adres detayı</label>
                        <textarea class="crm-input" id="ayar_adres" name="adres" rows="2" placeholder="Sokak, no, tarifi"><?= e((string) ($panelIsletme['adres'] ?? '')) ?></textarea>
                    </div>
                    <div class="form-group">
                        <label for="ayar_harita_link">Harita / Maps linki</label>
                        <input
                            class="crm-input"
                            type="url"
                            id="ayar_harita_link"
                            name="harita_link"
                            value="<?= e((string) ($panelIsletme['harita_link'] ?? '')) ?>"
                            placeholder="https://maps.google.com/… veya maps.app.goo.gl/…"
                            inputmode="url"
                        >
                        <p class="muted" style="margin:0.4rem 0 0;font-size:0.78rem">
                            Doldurursan müşteri vitrininde «Haritada gör» butonu çıkar. Boş bırakırsan görünmez.
                        </p>
                    </div>
                </div>
            </section>

            <section class="crm-ayarlar-bolum crm-ayarlar-bolum--collapse" data-calisma-accordion>
                <button
                    type="button"
                    class="crm-ayarlar-bolum__head crm-ayarlar-bolum__toggle"
                    data-calisma-toggle
                    aria-expanded="false"
                    aria-controls="ayarCalismaBody"
                >
                    <span class="crm-ayarlar-bolum__no">3</span>
                    <span class="crm-ayarlar-bolum__toggle-text">
                        <strong>Çalışma gün ve saatleri</strong>
                        <small>Gün ve saatleri düzenlemek için aç</small>
                    </span>
                    <span class="crm-calisma-chevron" aria-hidden="true"></span>
                </button>
                <div class="crm-ayarlar-bolum__body crm-calisma-body" id="ayarCalismaBody" data-calisma-body hidden>
                    <?php
                    $calismaSaatleri = isletme_calisma_saatleri_parse($panelIsletme['calisma_saatleri'] ?? null)
                        ?? isletme_calisma_saatleri_varsayilan();
                    $manuelKapali = (int) ($panelIsletme['manuel_kapali'] ?? 0) === 1;
                    $idPrefix = 'ayar_calisma';
                    require __DIR__ . '/isletme_calisma_form.php';
                    ?>
                </div>
            </section>

            <div class="crm-modal__foot">
                <button type="button" class="btn btn-ghost" data-ayarlar-close>Vazgeç</button>
                <button class="btn btn-primary" type="submit">Kaydet</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="crm-modal crm-confirm" id="crmConfirmModal" hidden>
    <div class="crm-modal__backdrop" data-crm-confirm-cancel></div>
    <div class="crm-modal__dialog crm-modal__dialog--sm crm-confirm__dialog" role="alertdialog" aria-modal="true" aria-labelledby="crmConfirmTitle" aria-describedby="crmConfirmText">
        <div class="crm-modal__head">
            <h2 id="crmConfirmTitle">Emin misin?</h2>
            <button type="button" class="crm-modal__x" data-crm-confirm-cancel aria-label="Kapat">×</button>
        </div>
        <div class="crm-modal__body crm-confirm__body">
            <p id="crmConfirmText"></p>
        </div>
        <div class="crm-modal__foot crm-confirm__foot">
            <button type="button" class="btn btn-ghost" data-crm-confirm-cancel id="crmConfirmCancel">Vazgeç</button>
            <button type="button" class="btn btn-danger" id="crmConfirmOk">Evet, sil</button>
        </div>
    </div>
</div>

<script>
(function () {
  var btn = document.getElementById('crmMenuBtn');
  var sidebar = document.getElementById('crmSidebar');
  if (btn && sidebar) {
    btn.addEventListener('click', function () {
      document.body.classList.toggle('crm-sidebar-open');
    });
  }
  document.addEventListener('click', function (e) {
    if (!document.body.classList.contains('crm-sidebar-open')) return;
    if (sidebar && sidebar.contains(e.target)) return;
    if (btn && btn.contains(e.target)) return;
    document.body.classList.remove('crm-sidebar-open');
  });

  var vitrinBtn = document.getElementById('crmVitrinBtn');
  var vitrinModal = document.getElementById('crmVitrinModal');
  var vitrinFrame = document.getElementById('crmVitrinFrame');
  var closeUrl = <?= json_encode(url('/pages/isletme/onizleme_kapat.php'), JSON_UNESCAPED_SLASHES) ?>;
  var ayarlarBtn = document.getElementById('crmAyarlarBtn');
  var ayarlarModal = document.getElementById('crmAyarlarModal');
  var borcUyariModal = document.getElementById('crmBorcUyariModal');
  var confirmModal = document.getElementById('crmConfirmModal');
  var confirmTitle = document.getElementById('crmConfirmTitle');
  var confirmText = document.getElementById('crmConfirmText');
  var confirmOk = document.getElementById('crmConfirmOk');
  var confirmCancel = document.getElementById('crmConfirmCancel');
  var confirmResolver = null;
  var confirmHadModalOpen = false;

  function openVitrin() {
    if (!vitrinModal || !vitrinFrame || !vitrinBtn) return;
    var src = vitrinBtn.getAttribute('data-vitrin-url') || '';
    if (!src) return;
    vitrinFrame.src = src;
    vitrinModal.hidden = false;
    document.body.classList.add('crm-vitrin-open');
  }

  function closeVitrin() {
    if (!vitrinModal || !vitrinFrame) return;
    vitrinModal.hidden = true;
    document.body.classList.remove('crm-vitrin-open');
    vitrinFrame.src = 'about:blank';
    try {
      fetch(closeUrl, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    } catch (err) {}
  }

  function openAyarlar() {
    if (!ayarlarModal) return;
    ayarlarModal.hidden = false;
    document.body.classList.add('crm-modal-open');
  }

  function closeAyarlar() {
    if (!ayarlarModal) return;
    ayarlarModal.hidden = true;
    if ((!borcUyariModal || borcUyariModal.hidden) && (!confirmModal || confirmModal.hidden)) {
      document.body.classList.remove('crm-modal-open');
    }
  }

  function closeBorcUyari() {
    if (!borcUyariModal) return;
    borcUyariModal.hidden = true;
    if ((!ayarlarModal || ayarlarModal.hidden) && (!confirmModal || confirmModal.hidden)) {
      document.body.classList.remove('crm-modal-open');
    }
  }

  function finishConfirm(result) {
    if (!confirmModal) return;
    confirmModal.hidden = true;
    if (!confirmHadModalOpen) {
      document.body.classList.remove('crm-modal-open');
    }
    var resolve = confirmResolver;
    confirmResolver = null;
    if (typeof resolve === 'function') resolve(!!result);
  }

  window.crmConfirm = function (message, opts) {
    opts = opts || {};
    return new Promise(function (resolve) {
      if (!confirmModal || !confirmText || !confirmOk) {
        resolve(window.confirm(message || 'Emin misin?'));
        return;
      }
      if (confirmResolver) {
        finishConfirm(false);
      }
      confirmResolver = resolve;
      confirmHadModalOpen = document.body.classList.contains('crm-modal-open');
      if (confirmTitle) confirmTitle.textContent = opts.title || 'Emin misin?';
      confirmText.textContent = message || 'Bu işlemi onaylıyor musun?';
      confirmOk.textContent = opts.okLabel || 'Evet, sil';
      if (confirmCancel) confirmCancel.textContent = opts.cancelLabel || 'Vazgeç';
      confirmOk.className = 'btn ' + (opts.okClass || 'btn-danger');
      confirmModal.hidden = false;
      document.body.classList.add('crm-modal-open');
      confirmOk.focus();
    });
  };

  if (confirmModal) {
    confirmModal.querySelectorAll('[data-crm-confirm-cancel]').forEach(function (el) {
      el.addEventListener('click', function () { finishConfirm(false); });
    });
    if (confirmOk) {
      confirmOk.addEventListener('click', function () { finishConfirm(true); });
    }
  }

  if (borcUyariModal) {
    document.body.classList.add('crm-modal-open');
    document.querySelectorAll('[data-borc-uyari-close]').forEach(function (el) {
      el.addEventListener('click', closeBorcUyari);
    });
  }

  if (vitrinBtn) vitrinBtn.addEventListener('click', openVitrin);
  document.querySelectorAll('[data-vitrin-close]').forEach(function (el) {
    el.addEventListener('click', closeVitrin);
  });
  if (ayarlarBtn) ayarlarBtn.addEventListener('click', openAyarlar);
  document.querySelectorAll('[data-ayarlar-close]').forEach(function (el) {
    el.addEventListener('click', closeAyarlar);
  });

  <?php if (!empty($panelOpenAyarlar)): ?>
  openAyarlar();
  <?php endif; ?>

  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    if (document.querySelector('.loc-picker.is-open')) return;
    if (confirmModal && !confirmModal.hidden) {
      finishConfirm(false);
      return;
    }
    if (borcUyariModal && !borcUyariModal.hidden) {
      closeBorcUyari();
      return;
    }
    if (vitrinModal && !vitrinModal.hidden) {
      closeVitrin();
      return;
    }
    if (ayarlarModal && !ayarlarModal.hidden) {
      closeAyarlar();
      return;
    }
    document.body.classList.remove('crm-sidebar-open');
  });

  function syncCalismaRow(row) {
    if (!row) return;
    var open = row.querySelector('[data-calisma-open]');
    var times = row.querySelector('.crm-calisma-times');
    var isOpen = !!(open && open.checked);
    row.classList.toggle('is-closed', !isOpen);
    if (times) times.setAttribute('aria-hidden', isOpen ? 'false' : 'true');
  }

  document.querySelectorAll('[data-calisma-row]').forEach(function (row) {
    syncCalismaRow(row);
    var open = row.querySelector('[data-calisma-open]');
    if (open) {
      open.addEventListener('change', function () { syncCalismaRow(row); });
    }
  });

  function setCalismaAccordion(root, open) {
    if (!root) return;
    var btn = root.querySelector('[data-calisma-toggle]');
    var body = root.querySelector('[data-calisma-body]');
    if (!btn || !body) return;
    root.classList.toggle('is-open', !!open);
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    body.hidden = !open;
  }

  document.querySelectorAll('[data-calisma-accordion]').forEach(function (root) {
    var btn = root.querySelector('[data-calisma-toggle]');
    if (!btn) return;
    btn.addEventListener('click', function () {
      var willOpen = !root.classList.contains('is-open');
      setCalismaAccordion(root, willOpen);
    });
  });

  if (window.location.hash === '#calisma-saatleri') {
    var panel = document.getElementById('calisma-saatleri');
    if (panel) {
      setCalismaAccordion(panel, true);
      try { panel.scrollIntoView({ behavior: 'smooth', block: 'start' }); } catch (err) {}
    }
  }
})();
</script>
<script src="<?= e(url('/assets/js/app.js')) ?>"></script>
</body>
</html>

<?php

declare(strict_types=1);
?>
        </div>
    </main>
</div>

<?php
$yonetimReturnPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '/pages/yonetim/index.php');
if (!str_starts_with($yonetimReturnPath, '/pages/yonetim/')) {
    $yonetimReturnPath = '/pages/yonetim/index.php';
}
$yonetimOpenAyarlar = isset($_GET['ayarlar']) && (string) $_GET['ayarlar'] === '1';
?>
<div class="crm-modal" id="crmAyarlarModal" <?= $yonetimOpenAyarlar ? '' : 'hidden' ?>>
    <div class="crm-modal__backdrop" data-ayarlar-close></div>
    <div class="crm-modal__dialog crm-modal__dialog--sm" role="dialog" aria-modal="true" aria-labelledby="crmAyarlarTitle">
        <div class="crm-modal__head">
            <h2 id="crmAyarlarTitle">Ayarlar</h2>
            <button type="button" class="crm-modal__x" data-ayarlar-close aria-label="Kapat">×</button>
        </div>
        <form method="post" action="<?= e(url('/pages/yonetim/ayarlar_guncelle.php')) ?>" class="crm-form crm-modal__body">
            <?= csrf_field() ?>
            <input type="hidden" name="return_to" value="<?= e($yonetimReturnPath) ?>">
            <div class="form-group">
                <label for="yonetim_ayar_ad">Ad soyad</label>
                <input class="crm-input" type="text" id="yonetim_ayar_ad" name="ad" required value="<?= e($panelUserAd) ?>">
            </div>
            <div class="form-group">
                <label for="yonetim_ayar_email">E-posta</label>
                <input class="crm-input" type="email" id="yonetim_ayar_email" value="<?= e((string) ($user['email'] ?? '')) ?>" disabled>
            </div>
            <p class="crm-form-section">Şifre değiştir</p>
            <p class="muted" style="margin:-0.35rem 0 0.75rem;font-size:0.82rem">Boş bırakırsan şifre değişmez.</p>
            <div class="form-group">
                <label for="yonetim_mevcut_sifre">Mevcut şifre</label>
                <input class="crm-input" type="password" id="yonetim_mevcut_sifre" name="mevcut_sifre" autocomplete="current-password">
            </div>
            <div class="form-group">
                <label for="yonetim_yeni_sifre">Yeni şifre</label>
                <input class="crm-input" type="password" id="yonetim_yeni_sifre" name="yeni_sifre" autocomplete="new-password" minlength="6">
            </div>
            <div class="form-group">
                <label for="yonetim_yeni_sifre2">Yeni şifre tekrar</label>
                <input class="crm-input" type="password" id="yonetim_yeni_sifre2" name="yeni_sifre2" autocomplete="new-password" minlength="6">
            </div>
            <div class="crm-modal__foot">
                <button type="button" class="btn btn-ghost" data-ayarlar-close>Vazgeç</button>
                <button class="btn btn-primary" type="submit">Kaydet</button>
            </div>
        </form>
    </div>
</div>

<div class="crm-modal crm-site-modal" id="crmSiteModal" hidden>
    <div class="crm-modal__backdrop" data-site-close></div>
    <div class="crm-modal__dialog crm-site-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="crmSiteTitle">
        <div class="crm-site-modal__bar">
            <strong id="crmSiteTitle">HızlıGelio</strong>
            <span>Anasayfa</span>
            <button type="button" class="crm-modal__x" data-site-close aria-label="Kapat">×</button>
        </div>
        <iframe class="crm-site-modal__frame" id="crmSiteFrame" title="HızlıGelio anasayfası" src="about:blank"></iframe>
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
  var ayarlarBtn = document.getElementById('crmAyarlarBtn');
  var ayarlarModal = document.getElementById('crmAyarlarModal');
  var siteBtn = document.getElementById('crmSiteBtn');
  var siteModal = document.getElementById('crmSiteModal');
  var siteFrame = document.getElementById('crmSiteFrame');
  var siteUrl = <?= json_encode(url('/pages/yonetim/site_onizleme.php'), JSON_UNESCAPED_SLASHES) ?>;
  var siteKapatUrl = <?= json_encode(url('/pages/yonetim/site_onizleme.php?kapat=1'), JSON_UNESCAPED_SLASHES) ?>;

  function modalLock() {
    var ayarlarAcik = ayarlarModal && !ayarlarModal.hidden;
    var siteAcik = siteModal && !siteModal.hidden;
    document.body.classList.toggle('crm-modal-open', ayarlarAcik || siteAcik);
  }

  function openAyarlar() {
    if (!ayarlarModal) return;
    ayarlarModal.hidden = false;
    modalLock();
  }

  function closeAyarlar() {
    if (!ayarlarModal || ayarlarModal.hidden) return;
    ayarlarModal.hidden = true;
    modalLock();
  }

  function openSite() {
    if (!siteModal) return;
    siteModal.hidden = false;
    if (siteFrame) siteFrame.src = siteUrl;
    modalLock();
  }

  function closeSite() {
    if (!siteModal || siteModal.hidden) return;
    siteModal.hidden = true;
    if (siteFrame) siteFrame.src = 'about:blank';
    modalLock();
    fetch(siteKapatUrl, { credentials: 'same-origin', cache: 'no-store' }).catch(function () {});
  }

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      document.body.classList.remove('crm-sidebar-open');
      if (siteModal && !siteModal.hidden) closeSite();
      else closeAyarlar();
    }
  });

  if (ayarlarBtn) ayarlarBtn.addEventListener('click', openAyarlar);
  document.querySelectorAll('[data-ayarlar-close]').forEach(function (el) {
    el.addEventListener('click', closeAyarlar);
  });
  if (siteBtn) siteBtn.addEventListener('click', openSite);
  document.querySelectorAll('[data-site-close]').forEach(function (el) {
    el.addEventListener('click', closeSite);
  });
  if ((ayarlarModal && !ayarlarModal.hidden) || (siteModal && !siteModal.hidden)) {
    modalLock();
  }
})();
</script>
<script src="<?= e(url('/assets/js/app.js')) ?>"></script>
</body>
</html>

<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('yonetici');

$alanlar = [1, 2, 3, 4];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'ekle') {
        $alan = (int) ($_POST['alan'] ?? 0);
        $baslik = trim((string) ($_POST['baslik'] ?? ''));
        $aciklama = trim((string) ($_POST['aciklama'] ?? ''));
        $gorselUrl = trim((string) ($_POST['gorsel_url'] ?? ''));
        $linkUrl = trim((string) ($_POST['link_url'] ?? ''));
        $sira = (int) ($_POST['sira'] ?? 0);

        if (!in_array($alan, $alanlar, true) || $baslik === '') {
            flash('error', 'Alan ve başlık zorunlu.');
            redirect('/pages/yonetim/reklamlar.php');
        }

        $pdo->prepare(
            'INSERT INTO isletme_panel_reklamlar (alan, baslik, aciklama, gorsel_url, link_url, aktif, sira)
             VALUES (?, ?, ?, ?, ?, 1, ?)'
        )->execute([
            $alan,
            $baslik,
            $aciklama !== '' ? $aciklama : null,
            $gorselUrl !== '' ? $gorselUrl : null,
            $linkUrl !== '' ? $linkUrl : null,
            $sira,
        ]);
        $yeniId = (int) $pdo->lastInsertId();
        try {
            if ($yeniId > 0 && !empty($_FILES['gorsel_file']['name'])) {
                $path = save_reklam_gorsel_upload($_FILES['gorsel_file'], $yeniId);
                if ($path) {
                    $pdo->prepare('UPDATE isletme_panel_reklamlar SET gorsel_url = ? WHERE id = ?')->execute([$path, $yeniId]);
                }
            }
            flash('success', 'Reklam eklendi.');
        } catch (Throwable $e) {
            flash('success', 'Reklam eklendi; görsel yüklenemedi: ' . $e->getMessage());
        }
        redirect('/pages/yonetim/reklamlar.php');
    }

    if ($action === 'guncelle') {
        $id = (int) ($_POST['id'] ?? 0);
        $alan = (int) ($_POST['alan'] ?? 0);
        $baslik = trim((string) ($_POST['baslik'] ?? ''));
        $aciklama = trim((string) ($_POST['aciklama'] ?? ''));
        $gorselUrl = trim((string) ($_POST['gorsel_url'] ?? ''));
        $linkUrl = trim((string) ($_POST['link_url'] ?? ''));
        $sira = (int) ($_POST['sira'] ?? 0);
        $aktif = isset($_POST['aktif']) ? 1 : 0;
        $gorselSil = isset($_POST['gorsel_sil']);

        if ($id < 1 || !in_array($alan, $alanlar, true) || $baslik === '') {
            flash('error', 'Geçersiz reklam bilgisi.');
            redirect('/pages/yonetim/reklamlar.php');
        }

        $cur = $pdo->prepare('SELECT gorsel_url FROM isletme_panel_reklamlar WHERE id = ? LIMIT 1');
        $cur->execute([$id]);
        $eski = $cur->fetchColumn();
        $gorsel = $eski !== false ? (string) $eski : '';

        try {
            if (!empty($_FILES['gorsel_file']['name'])) {
                $path = save_reklam_gorsel_upload($_FILES['gorsel_file'], $id);
                if ($path) {
                    if ($path !== $gorsel) {
                        reklam_gorsel_sil($gorsel);
                    }
                    $gorsel = $path;
                }
            } elseif ($gorselUrl !== '') {
                if ($gorselUrl !== $gorsel) {
                    reklam_gorsel_sil($gorsel);
                }
                $gorsel = $gorselUrl;
            } elseif ($gorselSil) {
                reklam_gorsel_sil($gorsel);
                $gorsel = '';
            }
        } catch (Throwable $e) {
            flash('error', $e->getMessage());
            redirect('/pages/yonetim/reklamlar.php');
        }

        $pdo->prepare(
            'UPDATE isletme_panel_reklamlar
             SET alan = ?, baslik = ?, aciklama = ?, gorsel_url = ?, link_url = ?, aktif = ?, sira = ?
             WHERE id = ?'
        )->execute([
            $alan,
            $baslik,
            $aciklama !== '' ? $aciklama : null,
            $gorsel !== '' ? $gorsel : null,
            $linkUrl !== '' ? $linkUrl : null,
            $aktif,
            $sira,
            $id,
        ]);
        flash('success', 'Reklam güncellendi.');
        redirect('/pages/yonetim/reklamlar.php');
    }

    if ($action === 'sil') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $cur = $pdo->prepare('SELECT gorsel_url FROM isletme_panel_reklamlar WHERE id = ? LIMIT 1');
            $cur->execute([$id]);
            $eski = $cur->fetchColumn();
            if ($eski !== false) {
                reklam_gorsel_sil((string) $eski);
            }
            $pdo->prepare('DELETE FROM isletme_panel_reklamlar WHERE id = ?')->execute([$id]);
        }
        flash('success', 'Reklam silindi.');
        redirect('/pages/yonetim/reklamlar.php');
    }

    redirect('/pages/yonetim/reklamlar.php');
}

$reklamlar = $pdo->query(
    'SELECT * FROM isletme_panel_reklamlar ORDER BY alan ASC, sira ASC, id DESC'
)->fetchAll();

$byAlan = [1 => [], 2 => [], 3 => [], 4 => []];
foreach ($reklamlar as $r) {
    $a = (int) $r['alan'];
    if (isset($byAlan[$a])) {
        $byAlan[$a][] = $r;
    }
}

$sonrakiSira = 1;
foreach ($reklamlar as $r) {
    $sonrakiSira = max($sonrakiSira, (int) $r['sira'] + 1);
}

$pageTitle = 'İşletme reklamları';
$yonetimNav = 'reklamlar';
require __DIR__ . '/../../includes/yonetim_header.php';
?>

<div class="section-head" style="margin-top:0">
    <div>
        <h1>İşletme paneli reklamları</h1>
        <p class="muted">Anasayfada 4 alan var. Aynı alana birden fazla reklam eklersen sırayla döner.</p>
    </div>
    <button type="button" class="btn btn-primary btn-sm" id="reklamEkleBtn">Yeni reklam</button>
</div>

<div class="yonetim-ad-slots">
    <?php foreach ($alanlar as $a): ?>
        <?php $adet = count($byAlan[$a]); ?>
        <section class="panel yonetim-ad-slot">
            <header class="yonetim-ad-slot__head">
                <div>
                    <h2>Alan <?= $a ?></h2>
                    <p class="muted"><?= $adet > 0 ? $adet . ' reklam · sırayla döner' : 'Henüz reklam yok' ?></p>
                </div>
                <span class="badge <?= $adet > 0 ? 'badge-aktif' : 'badge-pasif' ?>"><?= $adet > 0 ? 'Dolu' : 'Boş' ?></span>
            </header>
            <?php if ($adet === 0): ?>
                <p class="yonetim-ad-empty">Bu slota Yeni reklam ile içerik ekle. İşletme anasayfasında bu alan boş görünür.</p>
            <?php else: ?>
                <div class="yonetim-ad-list">
                    <?php foreach ($byAlan[$a] as $r): ?>
                        <?php
                        $rid = (int) $r['id'];
                        $gorselSrc = reklam_gorsel_src((string) ($r['gorsel_url'] ?? ''));
                        $hariciGorsel = preg_match('#^https?://#i', (string) ($r['gorsel_url'] ?? '')) === 1;
                        $aktif = (int) $r['aktif'] === 1;
                        ?>
                        <article class="yonetim-ad-item<?= $aktif ? '' : ' is-passive' ?>" data-reklam-card>
                            <div class="yonetim-ad-item__top">
                                <?php if ($gorselSrc !== ''): ?>
                                    <img class="yonetim-ad-item__thumb" src="<?= e($gorselSrc) ?>" alt="" width="128" height="72">
                                <?php else: ?>
                                    <div class="yonetim-ad-item__ph">Görsel yok</div>
                                <?php endif; ?>
                                <div class="yonetim-ad-item__id">
                                    <h3><?= e((string) $r['baslik']) ?></h3>
                                    <p class="muted"><?= e(trim((string) ($r['aciklama'] ?? '')) !== '' ? (string) $r['aciklama'] : 'Açıklama yok') ?></p>
                                </div>
                                <div class="yonetim-ad-item__meta">
                                    <span class="yonetim-kat-chip">Sıra <?= (int) $r['sira'] ?></span>
                                    <span class="badge <?= $aktif ? 'badge-aktif' : 'badge-pasif' ?>"><?= $aktif ? 'Aktif' : 'Pasif' ?></span>
                                    <button type="button" class="btn btn-ghost btn-sm" data-reklam-toggle>Detay</button>
                                </div>
                            </div>

                            <form method="post" enctype="multipart/form-data" class="yonetim-ad-edit" data-reklam-panel hidden>
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="guncelle">
                                <input type="hidden" name="id" value="<?= $rid ?>">
                                <div class="yonetim-ad-edit__fields">
                                    <div class="form-group">
                                        <label for="rek_alan_<?= $rid ?>">Alan</label>
                                        <select class="crm-input" id="rek_alan_<?= $rid ?>" name="alan" required>
                                            <?php foreach ($alanlar as $opt): ?>
                                                <option value="<?= $opt ?>" <?= (int) $r['alan'] === $opt ? 'selected' : '' ?>>Alan <?= $opt ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label for="rek_sira_<?= $rid ?>">Sıra</label>
                                        <input class="crm-input" type="number" id="rek_sira_<?= $rid ?>" name="sira" value="<?= (int) $r['sira'] ?>">
                                    </div>
                                    <div class="form-group">
                                        <label for="rek_baslik_<?= $rid ?>">Başlık</label>
                                        <input class="crm-input" type="text" id="rek_baslik_<?= $rid ?>" name="baslik" value="<?= e((string) $r['baslik']) ?>" required>
                                    </div>
                                    <div class="form-group">
                                        <label for="rek_aciklama_<?= $rid ?>">Açıklama</label>
                                        <input class="crm-input" type="text" id="rek_aciklama_<?= $rid ?>" name="aciklama" value="<?= e((string) ($r['aciklama'] ?? '')) ?>">
                                    </div>
                                    <div class="form-group is-full">
                                        <label for="rek_dosya_<?= $rid ?>">Görsel</label>
                                        <div class="yonetim-ad-preview" data-ad-preview>
                                            <div class="yonetim-ad-preview__frame" data-ad-preview-frame<?= $gorselSrc !== '' ? ' style="background-image:url(\'' . e($gorselSrc) . '\')"' : '' ?>>
                                                <?php if ($gorselSrc !== ''): ?>
                                                    <img class="yonetim-ad-preview__img" data-ad-preview-img src="<?= e($gorselSrc) ?>" alt="<?= e((string) $r['baslik']) ?>">
                                                <?php else: ?>
                                                    <img class="yonetim-ad-preview__img" data-ad-preview-img alt="" hidden>
                                                    <div class="yonetim-ad-preview__empty" data-ad-preview-empty>Görsel yok</div>
                                                <?php endif; ?>
                                            </div>
                                            <div class="yonetim-ad-preview__meta">
                                                <strong data-ad-preview-status><?= $gorselSrc !== '' ? 'Görsel yüklü' : 'Henüz görsel yok' ?></strong>
                                                <p data-ad-preview-note><?= $gorselSrc !== '' ? 'Soldaki resim kayıtlı. Yeni dosya seçersen kaydetmeden önce burada görünür.' : 'Dosya seçince önizleme burada çıkar. Kaydet ile yüklenir.' ?></p>
                                                <label class="btn btn-ghost btn-sm yonetim-ad-filebtn">
                                                    Görsel seç
                                                    <input class="yonetim-ad-file" type="file" id="rek_dosya_<?= $rid ?>" name="gorsel_file" accept="image/jpeg,image/png,image/webp,image/gif" data-ad-file>
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="form-group is-pair">
                                        <label for="rek_link_<?= $rid ?>">Tıklama linki</label>
                                        <input class="crm-input" type="url" id="rek_link_<?= $rid ?>" name="link_url" value="<?= e((string) ($r['link_url'] ?? '')) ?>" placeholder="https://...">
                                    </div>
                                    <div class="form-group is-pair">
                                        <label for="rek_url_<?= $rid ?>">Görsel adresi</label>
                                        <input class="crm-input" type="url" id="rek_url_<?= $rid ?>" name="gorsel_url" value="<?= $hariciGorsel ? e((string) $r['gorsel_url']) : '' ?>" placeholder="Dosya varsa boş bırak">
                                    </div>
                                    <div class="yonetim-ad-edit__bar">
                                        <div class="yonetim-ad-edit__checks">
                                            <label class="check-inline" style="margin:0">
                                                <input type="checkbox" name="aktif" value="1" <?= $aktif ? 'checked' : '' ?>>
                                                Aktif
                                            </label>
                                            <?php if ($gorselSrc !== ''): ?>
                                                <label class="check-inline" style="margin:0">
                                                    <input type="checkbox" name="gorsel_sil" value="1">
                                                    Görseli kaldır
                                                </label>
                                            <?php endif; ?>
                                        </div>
                                        <div class="yonetim-ad-edit__buttons">
                                            <button class="btn btn-primary btn-sm" type="submit">Kaydet</button>
                                            <button class="btn btn-danger btn-sm" type="submit" form="silReklam-<?= $rid ?>" data-confirm="Reklam silinsin mi?">Sil</button>
                                        </div>
                                    </div>
                                </div>
                            </form>
                            <form method="post" id="silReklam-<?= $rid ?>" hidden>
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="sil">
                                <input type="hidden" name="id" value="<?= $rid ?>">
                            </form>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
</div>

<div class="crm-modal" id="reklamEkleModal" hidden>
    <div class="crm-modal__backdrop" data-reklam-ekle-close></div>
    <div class="crm-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="reklamEkleTitle">
        <div class="crm-modal__head">
            <h2 id="reklamEkleTitle">Yeni reklam</h2>
            <button type="button" class="crm-modal__x" data-reklam-ekle-close aria-label="Kapat">×</button>
        </div>
        <form method="post" enctype="multipart/form-data" class="crm-form crm-modal__body kat-ekle-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="ekle">
            <div class="form-grid form-grid--2">
                <div class="form-group">
                    <label for="reklam_alan">Alan</label>
                    <select class="crm-input" id="reklam_alan" name="alan" required>
                        <?php foreach ($alanlar as $a): ?>
                            <option value="<?= $a ?>">Alan <?= $a ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="reklam_sira">Sıra</label>
                    <input class="crm-input" type="number" id="reklam_sira" name="sira" value="<?= $sonrakiSira ?>">
                </div>
            </div>
            <div class="form-group">
                <label for="reklam_baslik">Başlık</label>
                <input class="crm-input" type="text" id="reklam_baslik" name="baslik" required placeholder="Örn. Kampanya duyurusu">
            </div>
            <div class="form-group">
                <label for="reklam_aciklama">Açıklama</label>
                <input class="crm-input" type="text" id="reklam_aciklama" name="aciklama" placeholder="Kısa metin">
            </div>
            <div class="form-group">
                <label for="reklam_gorsel_file">Görsel</label>
                <div class="yonetim-ad-preview" data-ad-preview>
                    <div class="yonetim-ad-preview__frame" data-ad-preview-frame>
                        <img class="yonetim-ad-preview__img" data-ad-preview-img alt="" hidden>
                        <div class="yonetim-ad-preview__empty" data-ad-preview-empty>Görsel yok</div>
                    </div>
                    <div class="yonetim-ad-preview__meta">
                        <strong data-ad-preview-status>Henüz görsel yok</strong>
                        <p data-ad-preview-note>Dosya seçince önizleme burada çıkar.</p>
                        <label class="btn btn-ghost btn-sm yonetim-ad-filebtn">
                            Görsel seç
                            <input class="yonetim-ad-file" type="file" id="reklam_gorsel_file" name="gorsel_file" accept="image/jpeg,image/png,image/webp,image/gif" data-ad-file>
                        </label>
                    </div>
                </div>
            </div>
            <div class="form-group">
                <label for="reklam_gorsel_url">Görsel adresi</label>
                <input class="crm-input" type="url" id="reklam_gorsel_url" name="gorsel_url" placeholder="https://...">
            </div>
            <div class="form-group">
                <label for="reklam_link">Tıklama linki</label>
                <input class="crm-input" type="url" id="reklam_link" name="link_url" placeholder="https://...">
            </div>
            <p class="muted" style="margin:0;font-size:0.78rem">Dosya yüklersen adresin yerine o görsel kullanılır. JPG, PNG, WEBP veya GIF · en fazla 3 MB.</p>
            <div class="crm-modal__foot">
                <button type="button" class="btn btn-ghost" data-reklam-ekle-close>Vazgeç</button>
                <button class="btn btn-primary" type="submit">Ekle</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
  document.querySelectorAll('[data-reklam-card]').forEach(function (card) {
    var btn = card.querySelector('[data-reklam-toggle]');
    var panel = card.querySelector('[data-reklam-panel]');
    if (!btn || !panel) return;
    btn.addEventListener('click', function () {
      var open = panel.hidden;
      panel.hidden = !open;
      card.classList.toggle('is-open', open);
      btn.textContent = open ? 'Kapat' : 'Detay';
    });
  });

  document.querySelectorAll('[data-ad-file]').forEach(function (input) {
    input.addEventListener('change', function () {
      var box = input.closest('[data-ad-preview]');
      if (!box) return;
      var img = box.querySelector('[data-ad-preview-img]');
      var empty = box.querySelector('[data-ad-preview-empty]');
      var status = box.querySelector('[data-ad-preview-status]');
      var note = box.querySelector('[data-ad-preview-note]');
      var file = input.files && input.files[0];
      if (!file || !img) return;
      if (img.dataset.blobUrl) URL.revokeObjectURL(img.dataset.blobUrl);
      var blobUrl = URL.createObjectURL(file);
      img.dataset.blobUrl = blobUrl;
      img.src = blobUrl;
      img.hidden = false;
      if (empty) empty.hidden = true;
      var frame = box.querySelector('[data-ad-preview-frame]');
      if (frame) frame.style.backgroundImage = 'url("' + blobUrl + '")';
      if (status) status.textContent = 'Yeni dosya seçildi';
      if (note) note.textContent = file.name + ' · Kaydet’e basınca yüklenir.';
    });
  });

  var modal = document.getElementById('reklamEkleModal');
  var openBtn = document.getElementById('reklamEkleBtn');
  if (!modal || !openBtn) return;

  function lock() {
    var ayarlar = document.getElementById('crmAyarlarModal');
    var anyOpen = !modal.hidden || (ayarlar && !ayarlar.hidden);
    document.body.classList.toggle('crm-modal-open', anyOpen);
  }

  function openModal() {
    modal.hidden = false;
    lock();
    var input = document.getElementById('reklam_baslik');
    if (input) input.focus();
  }

  function closeModal() {
    if (modal.hidden) return;
    modal.hidden = true;
    lock();
  }

  openBtn.addEventListener('click', openModal);
  modal.querySelectorAll('[data-reklam-ekle-close]').forEach(function (el) {
    el.addEventListener('click', closeModal);
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeModal();
  });
})();
</script>

<?php require __DIR__ . '/../../includes/yonetim_footer.php'; ?>

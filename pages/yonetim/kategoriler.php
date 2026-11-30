<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('yonetici');

ensure_kategoriler_gorsel_column($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'ekle') {
        $ad = trim((string) ($_POST['ad'] ?? ''));
        $aciklama = trim((string) ($_POST['aciklama'] ?? ''));
        $sira = (int) ($_POST['sira'] ?? 0);
        if ($ad !== '') {
            $pdo->prepare(
                'INSERT INTO kategoriler (ad, aciklama, sira, aktif) VALUES (?, ?, ?, 1)'
            )->execute([$ad, $aciklama !== '' ? $aciklama : null, $sira]);
            $yeniId = (int) $pdo->lastInsertId();
            try {
                if ($yeniId > 0 && !empty($_FILES['gorsel_file']['name'])) {
                    $path = save_kategori_gorsel_upload($_FILES['gorsel_file'], $yeniId);
                    if ($path) {
                        $pdo->prepare('UPDATE kategoriler SET gorsel = ? WHERE id = ?')->execute([$path, $yeniId]);
                    }
                }
                flash('success', 'Kategori eklendi.');
            } catch (Throwable $e) {
                flash('success', 'Kategori eklendi; görsel yüklenemedi: ' . $e->getMessage());
            }
        }
    }

    if ($action === 'guncelle') {
        $id = (int) ($_POST['id'] ?? 0);
        $ad = trim((string) ($_POST['ad'] ?? ''));
        $aciklama = trim((string) ($_POST['aciklama'] ?? ''));
        $sira = (int) ($_POST['sira'] ?? 0);
        $aktif = isset($_POST['aktif']) ? 1 : 0;
        $gorselSil = isset($_POST['gorsel_sil']);

        if ($id > 0 && $ad !== '') {
            $cur = $pdo->prepare('SELECT gorsel FROM kategoriler WHERE id = ? LIMIT 1');
            $cur->execute([$id]);
            $mevcutGorsel = $cur->fetchColumn();
            $gorsel = $mevcutGorsel !== false ? (string) $mevcutGorsel : null;
            if ($gorselSil) {
                $gorsel = null;
            }

            try {
                if (!empty($_FILES['gorsel_file']['name'])) {
                    $path = save_kategori_gorsel_upload($_FILES['gorsel_file'], $id);
                    if ($path) {
                        $gorsel = $path;
                    }
                }
            } catch (Throwable $e) {
                flash('error', $e->getMessage());
                redirect('/pages/yonetim/kategoriler.php');
            }

            $pdo->prepare(
                'UPDATE kategoriler SET ad = ?, aciklama = ?, sira = ?, aktif = ?, gorsel = ? WHERE id = ?'
            )->execute([
                $ad,
                $aciklama !== '' ? $aciklama : null,
                $sira,
                $aktif,
                $gorsel !== '' ? $gorsel : null,
                $id,
            ]);
            flash('success', 'Kategori güncellendi.');
        }
    }

    redirect('/pages/yonetim/kategoriler.php');
}

$rows = $pdo->query('SELECT * FROM kategoriler ORDER BY sira ASC, ad ASC')->fetchAll();
$sonrakiSira = 1;
foreach ($rows as $row) {
    $sonrakiSira = max($sonrakiSira, (int) $row['sira'] + 1);
}

$pageTitle = 'Kategoriler';
$yonetimNav = 'kategoriler';
require __DIR__ . '/../../includes/yonetim_header.php';
?>

<div class="section-head" style="margin-top:0">
    <div>
        <h1>Kategoriler</h1>
        <p class="muted">Sırayla listelenir. Görseller anasayfa ve işletme menüsünde görünür.</p>
    </div>
    <button type="button" class="btn btn-primary btn-sm" id="katEkleBtn">Yeni kategori</button>
</div>

<?php if (!$rows): ?>
    <div class="crm-empty">
        <strong>Kategori yok</strong>
        <p class="muted">İlk kategoriyi Yeni kategori ile ekle.</p>
    </div>
<?php else: ?>
    <div class="yonetim-kat-list">
        <?php foreach ($rows as $row): ?>
            <?php
            $kid = (int) $row['id'];
            $preview = kategori_gorsel((string) $row['ad'], $kid, $row['gorsel'] ?? null);
            $hasCustom = trim((string) ($row['gorsel'] ?? '')) !== '';
            $aktif = (int) $row['aktif'] === 1;
            ?>
            <article class="panel yonetim-kat-card" data-kat-card>
                <div class="yonetim-kat-card__top">
                    <img class="yonetim-kat-card__thumb" src="<?= e($preview) ?>" alt="" width="112" height="64" loading="lazy">
                    <div class="yonetim-kat-card__id">
                        <h2><?= e((string) $row['ad']) ?></h2>
                        <p class="muted"><?= e(trim((string) ($row['aciklama'] ?? '')) !== '' ? (string) $row['aciklama'] : 'Açıklama yok') ?></p>
                    </div>
                    <span class="yonetim-kat-chip">Sıra <?= (int) $row['sira'] ?></span>
                    <span class="badge <?= $aktif ? 'badge-aktif' : 'badge-pasif' ?>"><?= $aktif ? 'Aktif' : 'Pasif' ?></span>
                    <span class="yonetim-kat-chip"><?= $hasCustom ? 'Özel görsel' : 'Otomatik görsel' ?></span>
                    <button type="button" class="btn btn-ghost btn-sm" data-kat-toggle>Düzenle</button>
                </div>

                <form method="post" enctype="multipart/form-data" class="yonetim-kat-card__edit" data-kat-panel hidden>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="guncelle">
                    <input type="hidden" name="id" value="<?= $kid ?>">
                    <figure class="yonetim-kat-card__preview">
                        <img src="<?= e($preview) ?>" alt="<?= e((string) $row['ad']) ?>">
                    </figure>
                    <div class="yonetim-kat-card__fields">
                        <div class="form-group">
                            <label for="kat_ad_<?= $kid ?>">Ad</label>
                            <input class="crm-input" type="text" id="kat_ad_<?= $kid ?>" name="ad" value="<?= e((string) $row['ad']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="kat_aciklama_<?= $kid ?>">Açıklama</label>
                            <input class="crm-input" type="text" id="kat_aciklama_<?= $kid ?>" name="aciklama" value="<?= e((string) ($row['aciklama'] ?? '')) ?>" placeholder="Opsiyonel">
                        </div>
                        <div class="form-group">
                            <label for="kat_sira_<?= $kid ?>">Sıra</label>
                            <input class="crm-input" type="number" id="kat_sira_<?= $kid ?>" name="sira" value="<?= (int) $row['sira'] ?>">
                        </div>
                        <div class="form-group is-wide">
                            <label for="kat_gorsel_<?= $kid ?>">Vitrin görseli</label>
                            <input class="crm-input crm-input--file" type="file" id="kat_gorsel_<?= $kid ?>" name="gorsel_file" accept="image/jpeg,image/png,image/webp,image/gif">
                        </div>
                        <div class="is-actions">
                            <label class="check-inline" style="margin:0">
                                <input type="checkbox" name="aktif" value="1" <?= $aktif ? 'checked' : '' ?>>
                                Aktif
                            </label>
                            <?php if ($hasCustom): ?>
                                <label class="check-inline" style="margin:0">
                                    <input type="checkbox" name="gorsel_sil" value="1">
                                    Görseli kaldır
                                </label>
                            <?php endif; ?>
                            <button class="btn btn-primary btn-sm" type="submit">Kaydet</button>
                        </div>
                    </div>
                </form>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="crm-modal" id="katEkleModal" hidden>
    <div class="crm-modal__backdrop" data-kat-ekle-close></div>
    <div class="crm-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="katEkleTitle">
        <div class="crm-modal__head">
            <h2 id="katEkleTitle">Yeni kategori</h2>
            <button type="button" class="crm-modal__x" data-kat-ekle-close aria-label="Kapat">×</button>
        </div>
        <form method="post" enctype="multipart/form-data" class="crm-form crm-modal__body kat-ekle-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="ekle">
            <div class="form-group">
                <label for="kat_yeni_ad">Ad</label>
                <input class="crm-input" type="text" id="kat_yeni_ad" name="ad" required>
            </div>
            <div class="form-group">
                <label for="kat_yeni_aciklama">Açıklama</label>
                <input class="crm-input" type="text" id="kat_yeni_aciklama" name="aciklama" placeholder="Opsiyonel">
            </div>
            <div class="form-group kat-ekle-form__sira">
                <label for="kat_yeni_sira">Sıra</label>
                <input class="crm-input" type="number" id="kat_yeni_sira" name="sira" value="<?= $sonrakiSira ?>">
            </div>
            <div class="form-group">
                <label for="kat_yeni_gorsel">Vitrin görseli</label>
                <input class="crm-input crm-input--file" type="file" id="kat_yeni_gorsel" name="gorsel_file" accept="image/jpeg,image/png,image/webp,image/gif">
            </div>
            <p class="muted" style="margin:0;font-size:0.78rem">Görsel kareye yakın olsun · en fazla 3 MB. Boş bırakırsan otomatik görsel kullanılır.</p>
            <div class="crm-modal__foot">
                <button type="button" class="btn btn-ghost" data-kat-ekle-close>Vazgeç</button>
                <button class="btn btn-primary" type="submit">Ekle</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
  document.querySelectorAll('[data-kat-card]').forEach(function (card) {
    var btn = card.querySelector('[data-kat-toggle]');
    var panel = card.querySelector('[data-kat-panel]');
    if (!btn || !panel) return;
    btn.addEventListener('click', function () {
      var open = panel.hidden;
      panel.hidden = !open;
      card.classList.toggle('is-open', open);
      btn.textContent = open ? 'Kapat' : 'Düzenle';
    });
  });

  var modal = document.getElementById('katEkleModal');
  var openBtn = document.getElementById('katEkleBtn');
  if (!modal || !openBtn) return;

  function lock() {
    var ayarlar = document.getElementById('crmAyarlarModal');
    var anyOpen = !modal.hidden || (ayarlar && !ayarlar.hidden);
    document.body.classList.toggle('crm-modal-open', anyOpen);
  }

  function openModal() {
    modal.hidden = false;
    lock();
    var input = document.getElementById('kat_yeni_ad');
    if (input) input.focus();
  }

  function closeModal() {
    if (modal.hidden) return;
    modal.hidden = true;
    lock();
  }

  openBtn.addEventListener('click', openModal);
  modal.querySelectorAll('[data-kat-ekle-close]').forEach(function (el) {
    el.addEventListener('click', closeModal);
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeModal();
  });
})();
</script>

<?php require __DIR__ . '/../../includes/yonetim_footer.php'; ?>

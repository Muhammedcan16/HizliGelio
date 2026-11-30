<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('isletme');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'ekle') {
        $ad = trim((string) ($_POST['ad'] ?? ''));
        $aciklama = trim((string) ($_POST['aciklama'] ?? ''));
        $sira = (int) ($_POST['sira'] ?? 0);
        if ($ad === '') {
            flash('error', 'Kategori adı zorunlu.');
        } else {
            $stmt = $pdo->prepare('INSERT INTO kategoriler (ad, aciklama, sira) VALUES (?, ?, ?)');
            $stmt->execute([$ad, $aciklama !== '' ? $aciklama : null, $sira]);
            flash('success', 'Kategori eklendi.');
        }
        redirect('/pages/isletme/kategoriler.php');
    }

    if ($action === 'guncelle') {
        $id = (int) ($_POST['id'] ?? 0);
        $ad = trim((string) ($_POST['ad'] ?? ''));
        $aciklama = trim((string) ($_POST['aciklama'] ?? ''));
        $sira = (int) ($_POST['sira'] ?? 0);
        $aktif = isset($_POST['aktif']) ? 1 : 0;
        if ($ad === '') {
            flash('error', 'Kategori adı zorunlu.');
        } else {
            $stmt = $pdo->prepare(
                'UPDATE kategoriler SET ad = ?, aciklama = ?, sira = ?, aktif = ? WHERE id = ?'
            );
            $stmt->execute([$ad, $aciklama !== '' ? $aciklama : null, $sira, $aktif, $id]);
            flash('success', 'Kategori güncellendi.');
        }
        redirect('/pages/isletme/kategoriler.php');
    }

    if ($action === 'sil') {
        $id = (int) ($_POST['id'] ?? 0);
        $count = $pdo->prepare('SELECT COUNT(*) FROM urunler WHERE kategori_id = ?');
        $count->execute([$id]);
        if ((int) $count->fetchColumn() > 0) {
            flash('error', 'Bu kategoride ürün var. Önce ürünleri taşıyın veya silin.');
        } else {
            $pdo->prepare('DELETE FROM kategoriler WHERE id = ?')->execute([$id]);
            flash('success', 'Kategori silindi.');
        }
        redirect('/pages/isletme/kategoriler.php');
    }

    if ($action === 'tasi') {
        $id = (int) ($_POST['id'] ?? 0);
        $yon = (string) ($_POST['yon'] ?? '');
        if (!in_array($yon, ['yukari', 'asagi'], true)) {
            flash('error', 'Geçersiz taşıma yönü.');
            redirect('/pages/isletme/kategoriler.php');
        }

        $orderedIds = $pdo->query('SELECT id FROM kategoriler ORDER BY sira ASC, ad ASC')
            ->fetchAll(PDO::FETCH_COLUMN);
        if (!crm_tasi_sira($pdo, 'kategoriler', $orderedIds, $id, $yon)) {
            flash('error', 'Kategori sırası güncellenemedi.');
        }
        redirect('/pages/isletme/kategoriler.php');
    }
}

$kategoriler = $pdo->query('SELECT * FROM kategoriler ORDER BY sira ASC, ad ASC')->fetchAll();

$urunlerByKat = [];
$isletmeId = current_isletme_id($pdo);
if ($isletmeId) {
    $urunStmt = $pdo->prepare(
        'SELECT id, kategori_id, ad, fiyat, aktif
         FROM urunler
         WHERE isletme_id = ?
         ORDER BY sira ASC, ad ASC'
    );
    $urunStmt->execute([$isletmeId]);
    foreach ($urunStmt->fetchAll() as $urun) {
        $urunlerByKat[(int) $urun['kategori_id']][] = $urun;
    }
}

$pageTitle = 'Kategoriler';
$isletmeNav = 'kategoriler';
require __DIR__ . '/../../includes/isletme_header.php';
?>

<div class="crm-page-toolbar">
    <p class="crm-lead" style="margin:0">Menü gruplarını yönet. Detay ile düzenle, yeni kategori için butonu kullan.</p>
    <button type="button" class="btn btn-primary" data-crm-open="modalKatEkle">+ Yeni kategori</button>
</div>

<?php if (!$kategoriler): ?>
    <div class="crm-empty">
        <strong>Kategori yok</strong>
        <p class="muted">İlk kategoriyi eklemek için butona tıkla.</p>
        <button type="button" class="btn btn-primary btn-sm" data-crm-open="modalKatEkle">Yeni kategori ekle</button>
    </div>
<?php else: ?>
    <div class="crm-table-wrap">
        <table class="crm-table">
            <thead>
            <tr>
                <th>Ad</th>
                <th>Açıklama</th>
                <th>Sıra</th>
                <th>Durum</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php
            $katToplam = count($kategoriler);
            foreach ($kategoriler as $katIdx => $kat):
                ?>
                <tr class="<?= (int) $kat['aktif'] ? '' : 'is-passive' ?>">
                    <td><strong><?= e($kat['ad']) ?></strong></td>
                    <td class="muted"><?= e((string) ($kat['aciklama'] ?: '—')) ?></td>
                    <td>#<?= (int) $kat['sira'] ?></td>
                    <td>
                        <?php if ((int) $kat['aktif']): ?>
                            <span class="badge badge-aktif">Aktif</span>
                        <?php else: ?>
                            <span class="badge badge-pasif">Pasif</span>
                        <?php endif; ?>
                    </td>
                    <td class="crm-table__actions">
                        <div class="crm-sort-btns" role="group" aria-label="Sıra">
                            <form method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="tasi">
                                <input type="hidden" name="id" value="<?= (int) $kat['id'] ?>">
                                <input type="hidden" name="yon" value="yukari">
                                <button
                                    class="btn btn-ghost btn-sm crm-sort-btn"
                                    type="submit"
                                    title="Yukarı taşı"
                                    aria-label="Yukarı taşı"
                                    <?= $katIdx === 0 ? 'disabled' : '' ?>
                                >▲</button>
                            </form>
                            <form method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="tasi">
                                <input type="hidden" name="id" value="<?= (int) $kat['id'] ?>">
                                <input type="hidden" name="yon" value="asagi">
                                <button
                                    class="btn btn-ghost btn-sm crm-sort-btn"
                                    type="submit"
                                    title="Aşağı taşı"
                                    aria-label="Aşağı taşı"
                                    <?= $katIdx >= $katToplam - 1 ? 'disabled' : '' ?>
                                >▼</button>
                            </form>
                        </div>
                        <button
                            type="button"
                            class="btn btn-ghost btn-sm"
                            data-crm-open="modalKatEdit-<?= (int) $kat['id'] ?>"
                        >Detay</button>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<!-- Yeni kategori modal -->
<div class="crm-modal" id="modalKatEkle" hidden>
    <div class="crm-modal__backdrop" data-crm-close></div>
    <div class="crm-modal__dialog crm-modal__dialog--sm" role="dialog" aria-modal="true" aria-labelledby="katEkleTitle">
        <div class="crm-modal__head">
            <h2 id="katEkleTitle">Yeni kategori</h2>
            <button type="button" class="crm-modal__x" data-crm-close aria-label="Kapat">×</button>
        </div>
        <form method="post" class="crm-form crm-modal__body">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="ekle">
            <div class="form-group">
                <label for="yeni_kat_ad">Ad</label>
                <input class="crm-input" type="text" id="yeni_kat_ad" name="ad" required placeholder="Örn: İçecekler">
            </div>
            <div class="form-group">
                <label for="yeni_kat_aciklama">Açıklama</label>
                <input class="crm-input" type="text" id="yeni_kat_aciklama" name="aciklama" placeholder="Opsiyonel kısa not">
            </div>
            <div class="form-group">
                <label for="yeni_kat_sira">Sıra</label>
                <input class="crm-input" type="number" id="yeni_kat_sira" name="sira" value="<?= count($kategoriler) + 1 ?>">
            </div>
            <div class="crm-modal__foot">
                <button type="button" class="btn btn-ghost" data-crm-close>Vazgeç</button>
                <button class="btn btn-primary" type="submit">Kategori ekle</button>
            </div>
        </form>
    </div>
</div>

<?php foreach ($kategoriler as $kat): ?>
    <div class="crm-modal" id="modalKatEdit-<?= (int) $kat['id'] ?>" hidden>
        <div class="crm-modal__backdrop" data-crm-close></div>
        <div class="crm-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="katEditTitle-<?= (int) $kat['id'] ?>">
            <div class="crm-modal__head">
                <h2 id="katEditTitle-<?= (int) $kat['id'] ?>"><?= e($kat['ad']) ?></h2>
                <button type="button" class="crm-modal__x" data-crm-close aria-label="Kapat">×</button>
            </div>
            <form method="post" class="crm-form crm-modal__body">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="guncelle">
                <input type="hidden" name="id" value="<?= (int) $kat['id'] ?>">
                <div class="form-group">
                    <label>Ad</label>
                    <input class="crm-input" type="text" name="ad" value="<?= e($kat['ad']) ?>" required>
                </div>
                <div class="form-group">
                    <label>Açıklama</label>
                    <input class="crm-input" type="text" name="aciklama" value="<?= e((string) $kat['aciklama']) ?>">
                </div>
                <div class="form-group">
                    <label>Sıra</label>
                    <input class="crm-input" type="number" name="sira" value="<?= (int) $kat['sira'] ?>">
                </div>
                <div class="crm-form__foot" style="margin-bottom:1rem">
                    <label class="crm-check">
                        <input type="checkbox" name="aktif" <?= (int) $kat['aktif'] ? 'checked' : '' ?>>
                        Aktif
                    </label>
                </div>
                <?php $katUrunleri = $urunlerByKat[(int) $kat['id']] ?? []; ?>
                <div class="kat-urunler">
                    <p class="kat-urunler__title">Bu kategorideki ürünler <span><?= count($katUrunleri) ?></span></p>
                    <?php if (!$katUrunleri): ?>
                        <p class="muted kat-urunler__empty">Bu kategoride kayıtlı ürün yok.</p>
                    <?php else: ?>
                        <ul class="kat-urunler__list">
                            <?php foreach ($katUrunleri as $urun): ?>
                                <li>
                                    <strong><?= e($urun['ad']) ?></strong>
                                    <span><?= e(money((float) $urun['fiyat'])) ?></span>
                                    <?php if ((int) $urun['aktif']): ?>
                                        <em class="badge badge-aktif">Aktif</em>
                                    <?php else: ?>
                                        <em class="badge badge-pasif">Pasif</em>
                                    <?php endif; ?>
                                    <a class="btn btn-ghost btn-sm kat-urunler__detay" href="<?= e(url('/pages/isletme/urunler.php?urun=' . (int) $urun['id'])) ?>">Detay</a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
                <div class="crm-modal__foot">
                    <button type="submit" form="silKat-<?= (int) $kat['id'] ?>" class="btn btn-danger btn-sm" data-confirm="Kategori silinsin mi?">Sil</button>
                    <div class="crm-modal__foot-right">
                        <button type="button" class="btn btn-ghost" data-crm-close>Vazgeç</button>
                        <button class="btn btn-primary" type="submit">Kaydet</button>
                    </div>
                </div>
            </form>
            <form method="post" id="silKat-<?= (int) $kat['id'] ?>" hidden>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="sil">
                <input type="hidden" name="id" value="<?= (int) $kat['id'] ?>">
            </form>
        </div>
    </div>
<?php endforeach; ?>

<script>
(function () {
  function openModal(id) {
    var el = document.getElementById(id);
    if (!el) return;
    el.hidden = false;
    document.body.classList.add('crm-modal-open');
  }
  function closeModals() {
    document.querySelectorAll('.crm-modal:not([hidden])').forEach(function (m) { m.hidden = true; });
    document.body.classList.remove('crm-modal-open');
  }
  document.querySelectorAll('[data-crm-open]').forEach(function (btn) {
    btn.addEventListener('click', function () { openModal(btn.getAttribute('data-crm-open')); });
  });
  document.querySelectorAll('[data-crm-close]').forEach(function (el) {
    el.addEventListener('click', closeModals);
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeModals();
  });
})();
</script>

<?php require __DIR__ . '/../../includes/isletme_footer.php'; ?>

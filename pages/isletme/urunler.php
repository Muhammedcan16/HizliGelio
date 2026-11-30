<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('isletme');

$isletmeId = current_isletme_id($pdo);
if (!$isletmeId) {
    flash('error', 'İşletme bilgilerini tamamlamalısın.');
    redirect('/pages/auth/isletme_kayit.php?tamamla=1');
}

$kategoriler = $pdo->query(
    'SELECT * FROM kategoriler ORDER BY sira ASC, ad ASC'
)->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'ekle') {
        $ad = trim((string) ($_POST['ad'] ?? ''));
        $aciklama = trim((string) ($_POST['aciklama'] ?? ''));
        $kategoriId = (int) ($_POST['kategori_id'] ?? 0);
        $fiyat = (float) ($_POST['fiyat'] ?? 0);
        $sira = (int) ($_POST['sira'] ?? 0);
        $gorselUrl = trim((string) ($_POST['gorsel_url'] ?? ''));

        if ($ad === '' || $kategoriId < 1 || $fiyat < 0) {
            flash('error', 'Ürün adı, kategori ve geçerli fiyat zorunlu.');
            redirect('/pages/isletme/urunler.php');
        }

        try {
            $stmt = $pdo->prepare(
                'INSERT INTO urunler (isletme_id, kategori_id, ad, aciklama, fiyat, stok, sira, gorsel, aktif)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)'
            );
            $stmt->execute([
                $isletmeId,
                $kategoriId,
                $ad,
                $aciklama !== '' ? $aciklama : null,
                $fiyat,
                999,
                $sira,
                $gorselUrl !== '' ? $gorselUrl : null,
            ]);
            $yeniId = (int) $pdo->lastInsertId();

            if (!empty($_FILES['gorsel_file']['name'])) {
                $path = save_urun_gorsel_upload($_FILES['gorsel_file'], $yeniId);
                if ($path) {
                    $pdo->prepare('UPDATE urunler SET gorsel = ? WHERE id = ? AND isletme_id = ?')
                        ->execute([$path, $yeniId, $isletmeId]);
                }
            }

            flash('success', 'Ürün eklendi.');
        } catch (Throwable $e) {
            flash('error', $e->getMessage());
        }
        redirect('/pages/isletme/urunler.php');
    }

    if ($action === 'guncelle') {
        $id = (int) ($_POST['id'] ?? 0);
        $ad = trim((string) ($_POST['ad'] ?? ''));
        $aciklama = trim((string) ($_POST['aciklama'] ?? ''));
        $kategoriId = (int) ($_POST['kategori_id'] ?? 0);
        $fiyat = (float) ($_POST['fiyat'] ?? 0);
        $sira = (int) ($_POST['sira'] ?? 0);
        $aktif = isset($_POST['aktif']) ? 1 : 0;
        $gorselUrl = trim((string) ($_POST['gorsel_url'] ?? ''));
        $gorselSil = isset($_POST['gorsel_sil']);

        $own = $pdo->prepare('SELECT * FROM urunler WHERE id = ? AND isletme_id = ? LIMIT 1');
        $own->execute([$id, $isletmeId]);
        $mevcut = $own->fetch();
        if (!$mevcut) {
            flash('error', 'Ürün bulunamadı.');
            redirect('/pages/isletme/urunler.php');
        }

        if ($ad === '' || $kategoriId < 1 || $fiyat < 0) {
            flash('error', 'Eksik veya geçersiz bilgi.');
            redirect('/pages/isletme/urunler.php');
        }

        try {
            $gorsel = $mevcut['gorsel'] ?? null;
            if ($gorselSil) {
                $gorsel = null;
            }
            if ($gorselUrl !== '') {
                $gorsel = $gorselUrl;
            }
            if (!empty($_FILES['gorsel_file']['name'])) {
                $path = save_urun_gorsel_upload($_FILES['gorsel_file'], $id);
                if ($path) {
                    $gorsel = $path;
                }
            }

            $stmt = $pdo->prepare(
                'UPDATE urunler
                 SET kategori_id = ?, ad = ?, aciklama = ?, fiyat = ?, sira = ?, gorsel = ?, aktif = ?
                 WHERE id = ? AND isletme_id = ?'
            );
            $stmt->execute([
                $kategoriId,
                $ad,
                $aciklama !== '' ? $aciklama : null,
                $fiyat,
                $sira,
                $gorsel,
                $aktif,
                $id,
                $isletmeId,
            ]);

            $gruplarPost = $_POST['gruplar'] ?? [];
            if (!is_array($gruplarPost)) {
                $gruplarPost = [];
            }
            urun_secenekleri_senkronize($pdo, $id, $gruplarPost);

            flash('success', 'Ürün ve özelleştirme seçenekleri güncellendi.');
        } catch (Throwable $e) {
            flash('error', $e->getMessage());
        }
        redirect('/pages/isletme/urunler.php');
    }

    if ($action === 'sil') {
        $id = (int) ($_POST['id'] ?? 0);
        $own = $pdo->prepare('SELECT id FROM urunler WHERE id = ? AND isletme_id = ?');
        $own->execute([$id, $isletmeId]);
        if (!$own->fetch()) {
            flash('error', 'Ürün bulunamadı.');
            redirect('/pages/isletme/urunler.php');
        }

        $used = $pdo->prepare('SELECT COUNT(*) FROM siparis_kalemleri WHERE urun_id = ?');
        $used->execute([$id]);
        if ((int) $used->fetchColumn() > 0) {
            $pdo->prepare('UPDATE urunler SET aktif = 0 WHERE id = ? AND isletme_id = ?')->execute([$id, $isletmeId]);
            flash('info', 'Ürün siparişlerde geçtiği için pasife alındı.');
        } else {
            $pdo->prepare('DELETE FROM urunler WHERE id = ? AND isletme_id = ?')->execute([$id, $isletmeId]);
            flash('success', 'Ürün silindi.');
        }
        redirect('/pages/isletme/urunler.php');
    }

    if ($action === 'tasi') {
        $id = (int) ($_POST['id'] ?? 0);
        $yon = (string) ($_POST['yon'] ?? '');
        if (!in_array($yon, ['yukari', 'asagi'], true)) {
            flash('error', 'Geçersiz taşıma yönü.');
            redirect('/pages/isletme/urunler.php');
        }

        $listStmt = $pdo->prepare(
            'SELECT u.id
             FROM urunler u
             JOIN kategoriler k ON k.id = u.kategori_id
             WHERE u.isletme_id = ?
             ORDER BY u.sira ASC, k.sira ASC, u.ad ASC'
        );
        $listStmt->execute([$isletmeId]);
        $orderedIds = $listStmt->fetchAll(PDO::FETCH_COLUMN);
        if (!crm_tasi_sira($pdo, 'urunler', $orderedIds, $id, $yon, $isletmeId)) {
            flash('error', 'Ürün sırası güncellenemedi.');
        }
        redirect('/pages/isletme/urunler.php');
    }
}

$urunStmt = $pdo->prepare(
    'SELECT u.*, k.ad AS kategori_adi
     FROM urunler u
     JOIN kategoriler k ON k.id = u.kategori_id
     WHERE u.isletme_id = ?
     ORDER BY u.sira ASC, k.sira ASC, u.ad ASC'
);
$urunStmt->execute([$isletmeId]);
$urunler = $urunStmt->fetchAll();

$urunSecenekMap = [];
foreach ($urunler as $uRow) {
    $uid = (int) $uRow['id'];
    $urunSecenekMap[$uid] = urun_secenek_gruplari_panel($pdo, $uid);
}

$pageTitle = 'Ürünler / Menü';
$isletmeNav = 'urunler';
require __DIR__ . '/../../includes/isletme_header.php';
?>

<div class="crm-page-toolbar">
    <p class="crm-lead" style="margin:0">Menü ürünlerini yönet. Detay’dan ürün bilgisi ve özelleştirme seçeneklerini (çıkar / ekstra / fiyat) birlikte kaydedersin.</p>
    <button type="button" class="btn btn-primary" data-crm-open="modalUrunEkle">+ Yeni ürün</button>
</div>

<?php if (!$urunler): ?>
    <div class="crm-empty">
        <strong>Henüz ürün yok</strong>
        <p class="muted">İlk ürününü eklemek için “Yeni ürün” butonuna tıkla.</p>
        <button type="button" class="btn btn-primary btn-sm" data-crm-open="modalUrunEkle">Yeni ürün ekle</button>
    </div>
<?php else: ?>
    <div class="crm-table-wrap">
        <table class="crm-table">
            <thead>
            <tr>
                <th>Ürün</th>
                <th>Kategori</th>
                <th>Fiyat</th>
                <th>Sıra</th>
                <th>Durum</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php
            $urunToplam = count($urunler);
            foreach ($urunler as $urunIdx => $urun):
                ?>
                <tr class="<?= (int) $urun['aktif'] ? '' : 'is-passive' ?>">
                    <td>
                        <div class="crm-table__product">
                            <img
                                src="<?= e(urun_gorsel((string) $urun['ad'], (int) $urun['id'], $urun['gorsel'] ?? null)) ?>"
                                alt=""
                            >
                            <strong><?= e($urun['ad']) ?></strong>
                        </div>
                    </td>
                    <td><?= e($urun['kategori_adi']) ?></td>
                    <td><?= e(money($urun['fiyat'])) ?></td>
                    <td>#<?= (int) $urun['sira'] ?></td>
                    <td>
                        <?php if ((int) $urun['aktif']): ?>
                            <span class="badge badge-aktif">Aktif</span>
                        <?php else: ?>
                            <span class="badge badge-pasif">Pasif</span>
                        <?php endif; ?>
                        <?php if (!empty($urunSecenekMap[(int) $urun['id']])): ?>
                            <span class="badge badge-yolda">Özelleştirme</span>
                        <?php endif; ?>
                    </td>
                    <td class="crm-table__actions">
                        <div class="crm-sort-btns" role="group" aria-label="Sıra">
                            <form method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="tasi">
                                <input type="hidden" name="id" value="<?= (int) $urun['id'] ?>">
                                <input type="hidden" name="yon" value="yukari">
                                <button
                                    class="btn btn-ghost btn-sm crm-sort-btn"
                                    type="submit"
                                    title="Yukarı taşı"
                                    aria-label="Yukarı taşı"
                                    <?= $urunIdx === 0 ? 'disabled' : '' ?>
                                >▲</button>
                            </form>
                            <form method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="tasi">
                                <input type="hidden" name="id" value="<?= (int) $urun['id'] ?>">
                                <input type="hidden" name="yon" value="asagi">
                                <button
                                    class="btn btn-ghost btn-sm crm-sort-btn"
                                    type="submit"
                                    title="Aşağı taşı"
                                    aria-label="Aşağı taşı"
                                    <?= $urunIdx >= $urunToplam - 1 ? 'disabled' : '' ?>
                                >▼</button>
                            </form>
                        </div>
                        <button
                            type="button"
                            class="btn btn-ghost btn-sm"
                            data-crm-open="modalUrunEdit-<?= (int) $urun['id'] ?>"
                        >Detay</button>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<!-- Yeni ürün modal -->
<div class="crm-modal" id="modalUrunEkle" hidden>
    <div class="crm-modal__backdrop" data-crm-close></div>
    <div class="crm-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="urunEkleTitle">
        <div class="crm-modal__head">
            <h2 id="urunEkleTitle">Yeni ürün ekle</h2>
            <button type="button" class="crm-modal__x" data-crm-close aria-label="Kapat">×</button>
        </div>
        <form method="post" enctype="multipart/form-data" class="crm-form crm-modal__body">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="ekle">
            <div class="form-grid form-grid--2">
                <div class="form-group">
                    <label for="yeni_ad">Ürün adı</label>
                    <input class="crm-input" type="text" id="yeni_ad" name="ad" required placeholder="Örn: Klasik Burger">
                </div>
                <div class="form-group">
                    <label for="yeni_kategori_id">Kategori</label>
                    <select class="crm-input" id="yeni_kategori_id" name="kategori_id" required>
                        <option value="">Seçin</option>
                        <?php foreach ($kategoriler as $kat): ?>
                            <option value="<?= (int) $kat['id'] ?>"><?= e($kat['ad']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-grid form-grid--2">
                <div class="form-group">
                    <label for="yeni_fiyat">Fiyat (₺)</label>
                    <input class="crm-input" type="number" step="0.01" min="0" id="yeni_fiyat" name="fiyat" required placeholder="0,00">
                </div>
                <div class="form-group">
                    <label for="yeni_sira">Menü sırası</label>
                    <input class="crm-input" type="number" id="yeni_sira" name="sira" value="<?= count($urunler) + 1 ?>">
                </div>
            </div>
            <div class="form-group">
                <label for="yeni_aciklama">İç not / açıklama</label>
                <input class="crm-input" type="text" id="yeni_aciklama" name="aciklama" placeholder="Panel notu, alerjen vb.">
            </div>
            <div class="form-grid form-grid--2">
                <div class="form-group">
                    <label for="yeni_gorsel_file">Ürün görseli</label>
                    <input class="crm-input crm-input--file" type="file" id="yeni_gorsel_file" name="gorsel_file" accept="image/jpeg,image/png,image/webp,image/gif">
                </div>
                <div class="form-group">
                    <label for="yeni_gorsel_url">veya görsel URL</label>
                    <input class="crm-input" type="url" id="yeni_gorsel_url" name="gorsel_url" placeholder="https://...">
                </div>
            </div>
            <div class="crm-modal__foot">
                <button type="button" class="btn btn-ghost" data-crm-close>Vazgeç</button>
                <button class="btn btn-primary" type="submit">Ürün ekle</button>
            </div>
        </form>
    </div>
</div>

<?php foreach ($urunler as $urun): ?>
    <?php
    $uid = (int) $urun['id'];
    $urunGruplar = $urunSecenekMap[$uid] ?? [];
    ?>
    <div class="crm-modal" id="modalUrunEdit-<?= $uid ?>" hidden>
        <div class="crm-modal__backdrop" data-crm-close></div>
        <div class="crm-modal__dialog crm-modal__dialog--lg" role="dialog" aria-modal="true" aria-labelledby="urunEditTitle-<?= $uid ?>">
            <div class="crm-modal__head">
                <h2 id="urunEditTitle-<?= $uid ?>"><?= e($urun['ad']) ?></h2>
                <button type="button" class="crm-modal__x" data-crm-close aria-label="Kapat">×</button>
            </div>
            <form method="post" enctype="multipart/form-data" class="crm-form crm-modal__body crm-urun-edit">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="guncelle">
                <input type="hidden" name="id" value="<?= $uid ?>">
                <input type="hidden" name="sira" value="<?= (int) $urun['sira'] ?>">

                <section class="crm-urun-edit__block">
                    <div class="crm-urun-edit__top">
                        <div class="crm-urun-edit__photo">
                            <img
                                src="<?= e(urun_gorsel((string) $urun['ad'], $uid, $urun['gorsel'] ?? null)) ?>"
                                alt="<?= e($urun['ad']) ?>"
                            >
                        </div>
                        <div class="crm-urun-edit__main">
                            <div class="form-group">
                                <label>Ürün adı</label>
                                <input class="crm-input" type="text" name="ad" value="<?= e($urun['ad']) ?>" required>
                            </div>
                            <div class="form-grid form-grid--2">
                                <div class="form-group">
                                    <label>Kategori</label>
                                    <select class="crm-input" name="kategori_id" required>
                                        <?php foreach ($kategoriler as $kat): ?>
                                            <option value="<?= (int) $kat['id'] ?>" <?= (int) $kat['id'] === (int) $urun['kategori_id'] ? 'selected' : '' ?>>
                                                <?= e($kat['ad']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label>Fiyat (₺)</label>
                                    <input class="crm-input" type="number" step="0.01" min="0" name="fiyat" value="<?= e((string) $urun['fiyat']) ?>" required>
                                </div>
                            </div>
                            <div class="form-group">
                                <label>Kısa açıklama</label>
                                <input class="crm-input" type="text" name="aciklama" value="<?= e((string) $urun['aciklama']) ?>" placeholder="Örn: Lavaş içinde">
                            </div>
                        </div>
                    </div>

                    <div class="crm-urun-edit__media">
                        <div class="form-group">
                            <label>Görsel yükle</label>
                            <input class="crm-input crm-input--file" type="file" name="gorsel_file" accept="image/jpeg,image/png,image/webp,image/gif">
                        </div>
                        <div class="form-group">
                            <label>veya görsel linki</label>
                            <input class="crm-input" type="url" name="gorsel_url" value="<?= e(preg_match('#^https?://#i', (string) ($urun['gorsel'] ?? '')) ? (string) $urun['gorsel'] : '') ?>" placeholder="https://...">
                        </div>
                    </div>

                    <div class="crm-urun-edit__toggles">
                        <label class="crm-check">
                            <input type="checkbox" name="aktif" <?= (int) $urun['aktif'] ? 'checked' : '' ?>>
                            Menüde göster
                        </label>
                        <?php if (!empty($urun['gorsel'])): ?>
                            <label class="crm-check">
                                <input type="checkbox" name="gorsel_sil" value="1">
                                Görseli kaldır
                            </label>
                        <?php endif; ?>
                    </div>
                </section>

                <section class="crm-urun-edit__block crm-urun-edit__block--opts">
                    <div class="crm-urun-edit__opts-head">
                        <div>
                            <strong>Müşteri seçenekleri</strong>
                            <p>İstemezsen çıkar, ekstralar gibi eklemeler. Ek ücret 0 ise müşteriye “Ücretsiz” yazar.</p>
                        </div>
                        <button type="button" class="btn btn-primary btn-sm" data-opt-add-group>+ Grup ekle</button>
                    </div>

                    <div class="crm-opt-editor" data-opt-editor>
                        <div class="crm-opt-editor__list" data-opt-list>
                            <?php if (!$urunGruplar): ?>
                                <div class="crm-opt-empty" data-opt-empty>
                                    <p>Henüz seçenek yok. Örn. “İstemezsen çıkar” veya “Ekstralar” grubu ekle.</p>
                                </div>
                            <?php endif; ?>
                            <?php foreach ($urunGruplar as $gIdx => $block): ?>
                                <?php
                                $grup = $block['grup'];
                                $secenekler = $block['secenekler'];
                                ?>
                                <div class="crm-opt-group" data-opt-group>
                                    <input type="hidden" name="gruplar[<?= (int) $gIdx ?>][id]" value="<?= (int) $grup['id'] ?>" data-opt-gid>
                                    <input type="hidden" name="gruplar[<?= (int) $gIdx ?>][sira]" value="<?= (int) $grup['sira'] ?>" data-opt-group-sira>

                                    <div class="crm-opt-group__title-row">
                                        <input
                                            class="crm-input crm-opt-group__title"
                                            type="text"
                                            name="gruplar[<?= (int) $gIdx ?>][baslik]"
                                            value="<?= e((string) $grup['baslik']) ?>"
                                            placeholder="Grup adı — örn. Ekstralar"
                                            data-opt-baslik
                                        >
                                        <button type="button" class="btn btn-ghost btn-sm crm-opt-group__del" data-opt-remove-group>Grubu sil</button>
                                    </div>

                                    <div class="crm-opt-group__meta">
                                        <label class="crm-opt-pill">
                                            <span>Nasıl seçilsin?</span>
                                            <select class="crm-input" name="gruplar[<?= (int) $gIdx ?>][tip]">
                                                <option value="cok" <?= ($grup['tip'] ?? '') === 'cok' ? 'selected' : '' ?>>Birden fazla seçebilir</option>
                                                <option value="tek" <?= ($grup['tip'] ?? '') === 'tek' ? 'selected' : '' ?>>Sadece birini seçsin</option>
                                            </select>
                                        </label>
                                        <label class="crm-check crm-opt-group__zorunlu">
                                            <input type="checkbox" name="gruplar[<?= (int) $gIdx ?>][zorunlu]" value="1" <?= !empty($grup['zorunlu']) ? 'checked' : '' ?>>
                                            Seçim zorunlu
                                        </label>
                                    </div>

                                    <div class="crm-opt-cols" aria-hidden="true">
                                        <span>Seçenek</span>
                                        <span>Ek ücret (₺)</span>
                                        <span></span>
                                    </div>
                                    <div class="crm-opt-group__options" data-opt-options>
                                        <?php foreach ($secenekler as $sIdx => $sec): ?>
                                            <div class="crm-opt-row" data-opt-row>
                                                <input type="hidden" name="gruplar[<?= (int) $gIdx ?>][secenekler][<?= (int) $sIdx ?>][id]" value="<?= (int) $sec['id'] ?>">
                                                <input type="hidden" name="gruplar[<?= (int) $gIdx ?>][secenekler][<?= (int) $sIdx ?>][sira]" value="<?= (int) $sec['sira'] ?>" data-opt-row-sira>
                                                <input type="hidden" name="gruplar[<?= (int) $gIdx ?>][secenekler][<?= (int) $sIdx ?>][aktif]" value="1">
                                                <input
                                                    class="crm-input"
                                                    type="text"
                                                    name="gruplar[<?= (int) $gIdx ?>][secenekler][<?= (int) $sIdx ?>][ad]"
                                                    value="<?= e((string) $sec['ad']) ?>"
                                                    placeholder="Örn. Extra cheddar"
                                                    aria-label="Seçenek adı"
                                                >
                                                <div class="crm-opt-row__price-wrap">
                                                    <input
                                                        class="crm-input crm-opt-row__price"
                                                        type="number"
                                                        step="0.01"
                                                        min="0"
                                                        name="gruplar[<?= (int) $gIdx ?>][secenekler][<?= (int) $sIdx ?>][fiyat_farki]"
                                                        value="<?= e(number_format((float) $sec['fiyat_farki'], 2, '.', '')) ?>"
                                                        placeholder="0"
                                                        aria-label="Ek ücret"
                                                    >
                                                    <small>0 = ücretsiz</small>
                                                </div>
                                                <button type="button" class="btn btn-ghost btn-sm" data-opt-remove-row aria-label="Seçeneği sil">Sil</button>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <button type="button" class="btn btn-ghost btn-sm crm-opt-add-opt" data-opt-add-option>+ Seçenek ekle</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </section>

                <div class="crm-modal__foot">
                    <button type="submit" form="silUrun-<?= $uid ?>" class="btn btn-danger btn-sm" data-confirm="Ürün silinsin / pasife alınsın mı?">Ürünü sil</button>
                    <div class="crm-modal__foot-right">
                        <button type="button" class="btn btn-ghost" data-crm-close>Vazgeç</button>
                        <button class="btn btn-primary" type="submit">Kaydet</button>
                    </div>
                </div>
            </form>
            <form method="post" id="silUrun-<?= $uid ?>" hidden>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="sil">
                <input type="hidden" name="id" value="<?= $uid ?>">
            </form>
        </div>
    </div>
<?php endforeach; ?>

<template id="tplOptGroup">
    <div class="crm-opt-group" data-opt-group>
        <input type="hidden" name="gruplar[__G__][id]" value="0" data-opt-gid>
        <input type="hidden" name="gruplar[__G__][sira]" value="1" data-opt-group-sira>
        <div class="crm-opt-group__title-row">
            <input class="crm-input crm-opt-group__title" type="text" name="gruplar[__G__][baslik]" value="" placeholder="Grup adı — örn. Ekstralar" data-opt-baslik>
            <button type="button" class="btn btn-ghost btn-sm crm-opt-group__del" data-opt-remove-group>Grubu sil</button>
        </div>
        <div class="crm-opt-group__meta">
            <label class="crm-opt-pill">
                <span>Nasıl seçilsin?</span>
                <select class="crm-input" name="gruplar[__G__][tip]">
                    <option value="cok" selected>Birden fazla seçebilir</option>
                    <option value="tek">Sadece birini seçsin</option>
                </select>
            </label>
            <label class="crm-check crm-opt-group__zorunlu">
                <input type="checkbox" name="gruplar[__G__][zorunlu]" value="1">
                Seçim zorunlu
            </label>
        </div>
        <div class="crm-opt-cols" aria-hidden="true">
            <span>Seçenek</span>
            <span>Ek ücret (₺)</span>
            <span></span>
        </div>
        <div class="crm-opt-group__options" data-opt-options></div>
        <button type="button" class="btn btn-ghost btn-sm crm-opt-add-opt" data-opt-add-option>+ Seçenek ekle</button>
    </div>
</template>

<template id="tplOptRow">
    <div class="crm-opt-row" data-opt-row>
        <input type="hidden" name="gruplar[__G__][secenekler][__S__][id]" value="0">
        <input type="hidden" name="gruplar[__G__][secenekler][__S__][sira]" value="1" data-opt-row-sira>
        <input type="hidden" name="gruplar[__G__][secenekler][__S__][aktif]" value="1">
        <input class="crm-input" type="text" name="gruplar[__G__][secenekler][__S__][ad]" value="" placeholder="Örn. Extra cheddar" aria-label="Seçenek adı">
        <div class="crm-opt-row__price-wrap">
            <input class="crm-input crm-opt-row__price" type="number" step="0.01" min="0" name="gruplar[__G__][secenekler][__S__][fiyat_farki]" value="0" placeholder="0" aria-label="Ek ücret">
            <small>0 = ücretsiz</small>
        </div>
        <button type="button" class="btn btn-ghost btn-sm" data-opt-remove-row aria-label="Seçeneği sil">Sil</button>
    </div>
</template>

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
    if (e.key !== 'Escape') return;
    var confirmEl = document.getElementById('crmConfirmModal');
    if (confirmEl && !confirmEl.hidden) return;
    closeModals();
  });

  var acilacakUrun = new URLSearchParams(location.search).get('urun');
  if (acilacakUrun && /^\d+$/.test(acilacakUrun)) {
    openModal('modalUrunEdit-' + acilacakUrun);
  }

  var tplGroup = document.getElementById('tplOptGroup');
  var tplRow = document.getElementById('tplOptRow');

  function syncEmpty(editor) {
    var list = editor.querySelector('[data-opt-list]');
    if (!list) return;
    var hasGroup = list.querySelector('[data-opt-group]');
    var empty = list.querySelector('[data-opt-empty]');
    if (hasGroup) {
      if (empty) empty.remove();
      return;
    }
    if (!empty) {
      empty = document.createElement('div');
      empty.className = 'crm-opt-empty';
      empty.setAttribute('data-opt-empty', '');
      empty.innerHTML = '<p>Henüz seçenek yok. Örn. “İstemezsen çıkar” veya “Ekstralar” grubu ekle.</p>';
      list.appendChild(empty);
    }
  }

  function reindexEditor(editor) {
    var list = editor.querySelector('[data-opt-list]');
    if (!list) return;
    list.querySelectorAll('[data-opt-group]').forEach(function (group, gIdx) {
      group.querySelectorAll('[name]').forEach(function (el) {
        el.name = el.name.replace(/gruplar\[\d+]/, 'gruplar[' + gIdx + ']');
      });
      var gSira = group.querySelector('[data-opt-group-sira]');
      if (gSira) gSira.value = String(gIdx + 1);
      group.querySelectorAll('[data-opt-row]').forEach(function (row, sIdx) {
        row.querySelectorAll('[name]').forEach(function (el) {
          el.name = el.name.replace(/\[secenekler\]\[\d+\]/, '[secenekler][' + sIdx + ']');
        });
        var rSira = row.querySelector('[data-opt-row-sira]');
        if (rSira) rSira.value = String(sIdx + 1);
      });
    });
    syncEmpty(editor);
  }

  function addOptionRow(group, focus) {
    if (!tplRow) return;
    var editor = group.closest('[data-opt-editor]');
    var wrap = group.querySelector('[data-opt-options]');
    if (!wrap) return;
    var html = tplRow.innerHTML.replace(/__G__/g, '0').replace(/__S__/g, '0');
    var tmp = document.createElement('div');
    tmp.innerHTML = html.trim();
    var row = tmp.firstElementChild;
    wrap.appendChild(row);
    reindexEditor(editor);
    if (focus) {
      var ad = row.querySelector('input[name*="[ad]"]');
      if (ad) ad.focus();
    }
  }

  function addGroup(editor) {
    if (!tplGroup) return;
    var list = editor.querySelector('[data-opt-list]');
    if (!list) return;
    var html = tplGroup.innerHTML.replace(/__G__/g, '0');
    var tmp = document.createElement('div');
    tmp.innerHTML = html.trim();
    var group = tmp.firstElementChild;
    list.appendChild(group);
    addOptionRow(group, false);
    reindexEditor(editor);
    var baslik = group.querySelector('[data-opt-baslik]');
    if (baslik) baslik.focus();
  }

  document.querySelectorAll('.crm-urun-edit').forEach(function (form) {
    var editor = form.querySelector('[data-opt-editor]');
    if (!editor) return;

    form.addEventListener('click', function (e) {
      var t = e.target;
      if (!(t instanceof Element)) return;

      var addGroupBtn = t.closest('[data-opt-add-group]');
      if (addGroupBtn && form.contains(addGroupBtn) && !addGroupBtn.closest('[data-opt-group]')) {
        e.preventDefault();
        addGroup(editor);
        return;
      }

      var addOpt = t.closest('[data-opt-add-option]');
      if (addOpt && editor.contains(addOpt)) {
        e.preventDefault();
        var group = addOpt.closest('[data-opt-group]');
        if (group) addOptionRow(group, true);
        return;
      }

      var remRow = t.closest('[data-opt-remove-row]');
      if (remRow && editor.contains(remRow)) {
        e.preventDefault();
        var row = remRow.closest('[data-opt-row]');
        if (row) row.remove();
        reindexEditor(editor);
        return;
      }

      var remGroup = t.closest('[data-opt-remove-group]');
      if (remGroup && editor.contains(remGroup)) {
        e.preventDefault();
        var g = remGroup.closest('[data-opt-group]');
        if (!g) return;
        var baslik = (g.querySelector('[data-opt-baslik]') || {}).value || '';
        baslik = String(baslik || '').trim();
        var msg = baslik
          ? ('“' + baslik + '” grubu ve içindeki seçenekler silinecek.')
          : 'Bu grup ve içindeki seçenekler silinecek.';
        var doRemove = function () {
          g.remove();
          reindexEditor(editor);
        };
        if (typeof window.crmConfirm === 'function') {
          window.crmConfirm(msg, {
            title: 'Grubu sil',
            okLabel: 'Grubu sil',
            cancelLabel: 'Vazgeç'
          }).then(function (ok) {
            if (ok) doRemove();
          });
        } else if (window.confirm(msg)) {
          doRemove();
        }
      }
    });
  });
})();
</script>

<?php require __DIR__ . '/../../includes/isletme_footer.php'; ?>

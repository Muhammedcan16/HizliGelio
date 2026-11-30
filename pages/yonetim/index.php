<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('yonetici');

$stats = [
    'isletme' => (int) $pdo->query('SELECT COUNT(*) FROM isletmeler')->fetchColumn(),
    'isletme_aktif' => (int) $pdo->query("SELECT COUNT(*) FROM isletmeler WHERE durum = 'aktif'")->fetchColumn(),
    'isletme_beklemede' => (int) $pdo->query("SELECT COUNT(*) FROM isletmeler WHERE durum = 'beklemede'")->fetchColumn(),
    'musteri' => (int) $pdo->query("SELECT COUNT(*) FROM kullanicilar WHERE rol = 'musteri'")->fetchColumn(),
    'siparis' => (int) $pdo->query('SELECT COUNT(*) FROM siparisler')->fetchColumn(),
];

try {
    $stats['ciro'] = (float) $pdo->query(
        "SELECT COALESCE(SUM(tutar), 0) FROM isletme_borc_odemeleri WHERE durum = 'onaylandi'"
    )->fetchColumn();
    $stats['odeme_bekleyen'] = (float) $pdo->query(
        "SELECT COALESCE(SUM(tutar), 0) FROM isletme_borc_odemeleri WHERE durum = 'beklemede'"
    )->fetchColumn();
} catch (Throwable $e) {
    $stats['ciro'] = 0.0;
    $stats['odeme_bekleyen'] = 0.0;
}

$sonSiparisler = $pdo->query(
    "SELECT s.id, s.toplam, s.durum, s.created_at, i.isletme_adi, k.ad AS musteri_ad
     FROM siparisler s
     JOIN isletmeler i ON i.id = s.isletme_id
     JOIN kullanicilar k ON k.id = s.musteri_id
     ORDER BY s.id DESC
     LIMIT 8"
)->fetchAll();

$sonOdemeler = [];
try {
    $sonOdemeler = $pdo->query(
        "SELECT o.id, o.tutar, o.yontem, o.durum, o.referans, o.created_at, i.isletme_adi
         FROM isletme_borc_odemeleri o
         JOIN isletmeler i ON i.id = o.isletme_id
         ORDER BY o.created_at DESC, o.id DESC
         LIMIT 8"
    )->fetchAll();
} catch (Throwable $e) {
    $sonOdemeler = [];
}

$odemeYontemLabel = static function (string $y): string {
    return match ($y) {
        'havale_eft' => 'Havale / EFT',
        'kredi_karti' => 'Kredi kartı',
        default => $y,
    };
};

$alinacak = yonetim_alinacak_odemeler($pdo);

$carkIsletmeler = $pdo->query('SELECT id, isletme_adi FROM isletmeler ORDER BY isletme_adi ASC')->fetchAll();
$carkIsletmeSet = [];
foreach ($carkIsletmeler as $isletme) {
    $carkIsletmeSet[(int) $isletme['id']] = true;
}

$carkDilimOku = static function (array $post) use ($carkIsletmeSet): array {
    $etiket = trim((string) ($post['etiket'] ?? ''));
    $tip = (string) ($post['tip'] ?? '');
    if (!in_array($tip, ['yuzde', 'tutar', 'bos'], true)) {
        return ['ok' => false, 'message' => 'Dilim türü geçersiz.'];
    }

    $deger = (float) str_replace(',', '.', (string) ($post['deger'] ?? '0'));
    $minSepet = (float) str_replace(',', '.', (string) ($post['min_sepet'] ?? '0'));
    $agirlik = (int) ($post['agirlik'] ?? 1);
    $sira = (int) ($post['sira'] ?? 0);
    $renk = strtolower(trim((string) ($post['renk'] ?? '#ff6a00')));
    $aciklama = trim((string) ($post['aciklama'] ?? ''));
    $aktif = isset($post['aktif']) ? 1 : 0;
    $isletmeJson = null;

    if (!preg_match('/^#[0-9a-f]{6}$/', $renk)) {
        return ['ok' => false, 'message' => 'Renk seçimi geçersiz.'];
    }
    if (mb_strlen($etiket) > 16) {
        return ['ok' => false, 'message' => 'Çark yazısı en fazla 16 karakter olabilir.'];
    }

    if ($tip === 'bos') {
        $deger = 0;
        $minSepet = 0;
        if ($etiket === '') {
            $etiket = 'Tekrar';
        }
    } else {
        if ($tip === 'yuzde' && ($deger < 1 || $deger > 100)) {
            return ['ok' => false, 'message' => 'Yüzde indirim 1 ile 100 arasında olmalı.'];
        }
        if ($tip === 'tutar' && $deger <= 0) {
            return ['ok' => false, 'message' => 'Tutar indirimi 0’dan büyük olmalı.'];
        }
        if ($minSepet < 0) {
            return ['ok' => false, 'message' => 'Minimum sepet negatif olamaz.'];
        }
        if ($etiket === '') {
            $etiket = $tip === 'tutar'
                ? ((string) (int) $deger) . '₺'
                : '%' . (string) (int) $deger;
        }
        $ids = array_values(array_unique(array_map('intval', (array) ($post['isletme_ids'] ?? []))));
        $ids = array_values(array_filter($ids, static fn (int $id): bool => $id > 0 && isset($carkIsletmeSet[$id])));
        if ($ids) {
            $isletmeJson = json_encode($ids, JSON_UNESCAPED_UNICODE);
        }
    }

    return [
        'ok' => true,
        'row' => [
            'etiket' => $etiket,
            'tip' => $tip,
            'deger' => round($deger, 2),
            'min_sepet' => round($minSepet, 2),
            'isletme_ids' => $isletmeJson,
            'aciklama' => $aciklama !== '' ? $aciklama : null,
            'renk' => $renk,
            'agirlik' => max(1, min(20, $agirlik)),
            'aktif' => $aktif,
            'sira' => $sira,
        ],
    ];
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'cark_ekle' || $action === 'cark_guncelle') {
        $okunan = $carkDilimOku($_POST);
        if (!$okunan['ok']) {
            flash('error', (string) $okunan['message']);
            redirect('/pages/yonetim/index.php');
        }
        $row = $okunan['row'];
        if ((int) $row['aktif'] === 1) {
            $haric = $action === 'cark_guncelle' ? (int) ($_POST['id'] ?? 0) : 0;
            $say = $pdo->prepare('SELECT COUNT(*) FROM kupon_oduller WHERE aktif = 1 AND id <> ?');
            $say->execute([$haric]);
            if ((int) $say->fetchColumn() >= 12) {
                flash('error', 'Çarkta en fazla 12 dilim görünebilir.');
                redirect('/pages/yonetim/index.php');
            }
        }

        if ($action === 'cark_ekle') {
            $pdo->prepare(
                'INSERT INTO kupon_oduller (etiket, tip, deger, min_sepet, isletme_ids, aciklama, renk, agirlik, aktif, sira)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $row['etiket'],
                $row['tip'],
                $row['deger'],
                $row['min_sepet'],
                $row['isletme_ids'],
                $row['aciklama'],
                $row['renk'],
                $row['agirlik'],
                $row['aktif'],
                $row['sira'],
            ]);
            flash('success', 'Çark dilimi eklendi.');
        } else {
            $id = (int) ($_POST['id'] ?? 0);
            $var = $pdo->prepare('SELECT id FROM kupon_oduller WHERE id = ? LIMIT 1');
            $var->execute([$id]);
            if ($id < 1 || !$var->fetch()) {
                flash('error', 'Dilim bulunamadı.');
                redirect('/pages/yonetim/index.php');
            }
            $pdo->prepare(
                'UPDATE kupon_oduller
                 SET etiket = ?, tip = ?, deger = ?, min_sepet = ?, isletme_ids = ?, aciklama = ?, renk = ?, agirlik = ?, aktif = ?, sira = ?
                 WHERE id = ?'
            )->execute([
                $row['etiket'],
                $row['tip'],
                $row['deger'],
                $row['min_sepet'],
                $row['isletme_ids'],
                $row['aciklama'],
                $row['renk'],
                $row['agirlik'],
                $row['aktif'],
                $row['sira'],
                $id,
            ]);
            flash('success', 'Çark dilimi güncellendi.');
        }
        redirect('/pages/yonetim/index.php');
    }

    if ($action === 'cark_sil') {
        $id = (int) ($_POST['id'] ?? 0);
        $var = $pdo->prepare('SELECT id FROM kupon_oduller WHERE id = ? LIMIT 1');
        $var->execute([$id]);
        if ($id < 1 || !$var->fetch()) {
            flash('error', 'Dilim bulunamadı.');
            redirect('/pages/yonetim/index.php');
        }
        $kullanildi = $pdo->prepare('SELECT COUNT(*) FROM musteri_kuponlar WHERE odul_id = ?');
        $kullanildi->execute([$id]);
        if ((int) $kullanildi->fetchColumn() > 0) {
            $pdo->prepare('UPDATE kupon_oduller SET aktif = 0 WHERE id = ?')->execute([$id]);
            flash('success', 'Bu dilim kazanılmış kuponlarda durduğu için silinmedi, çarktan kaldırıldı.');
        } else {
            $pdo->prepare('DELETE FROM kupon_oduller WHERE id = ?')->execute([$id]);
            flash('success', 'Çark dilimi silindi.');
        }
        redirect('/pages/yonetim/index.php');
    }
}

$carkDilimler = $pdo->query(
    'SELECT * FROM kupon_oduller ORDER BY aktif DESC, sira ASC, id ASC'
)->fetchAll();
$carkAktif = array_values(array_filter(
    $carkDilimler,
    static fn (array $row): bool => (int) $row['aktif'] === 1
));
$carkSonrakiSira = 1;
foreach ($carkDilimler as $dilim) {
    $carkSonrakiSira = max($carkSonrakiSira, (int) $dilim['sira'] + 1);
}
$carkN = max(1, count($carkAktif));
$carkConicParts = [];
foreach ($carkAktif as $i => $dilim) {
    $start = ($i / $carkN) * 360;
    $end = (($i + 1) / $carkN) * 360;
    $carkConicParts[] = (string) $dilim['renk'] . ' ' . $start . 'deg ' . $end . 'deg';
}
$carkConic = $carkConicParts ? implode(', ', $carkConicParts) : '#e8e8e8 0deg 360deg';

$carkTipLabel = static function (string $tip): string {
    return match ($tip) {
        'tutar' => 'Tutar',
        'bos' => 'Boş',
        default => 'Yüzde',
    };
};

$carkFormAlan = static function (array $row, string $idPrefix) use ($carkIsletmeler): void {
    $tip = (string) ($row['tip'] ?? 'yuzde');
    $secili = array_flip(kupon_isletme_ids(isset($row['isletme_ids']) ? (string) $row['isletme_ids'] : null) ?? []);
    $renk = (string) ($row['renk'] ?? '#ff6a00');
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $renk)) {
        $renk = '#ff6a00';
    }
    ?>
    <div class="yonetim-cark__pair">
        <div class="form-group">
            <label for="<?= e($idPrefix) ?>_etiket">Çark yazısı</label>
            <input class="crm-input" id="<?= e($idPrefix) ?>_etiket" name="etiket" maxlength="16" value="<?= e((string) ($row['etiket'] ?? '')) ?>" placeholder="%10" required>
        </div>
        <div class="form-group">
            <label for="<?= e($idPrefix) ?>_tip">Tür</label>
            <select class="crm-input" id="<?= e($idPrefix) ?>_tip" name="tip" data-cark-tip>
                <option value="yuzde" <?= $tip === 'yuzde' ? 'selected' : '' ?>>Yüzde</option>
                <option value="tutar" <?= $tip === 'tutar' ? 'selected' : '' ?>>Tutar</option>
                <option value="bos" <?= $tip === 'bos' ? 'selected' : '' ?>>Boş dilim</option>
            </select>
        </div>
    </div>
    <div class="yonetim-cark__pair" data-cark-prize>
        <div class="form-group">
            <label for="<?= e($idPrefix) ?>_deger">Değer</label>
            <input class="crm-input" id="<?= e($idPrefix) ?>_deger" name="deger" type="number" min="0" step="1" value="<?= e((string) (int) ($row['deger'] ?? 10)) ?>">
        </div>
        <div class="form-group">
            <label for="<?= e($idPrefix) ?>_min">Min. sepet</label>
            <input class="crm-input" id="<?= e($idPrefix) ?>_min" name="min_sepet" type="number" min="0" step="1" value="<?= e((string) (int) ($row['min_sepet'] ?? 150)) ?>">
        </div>
    </div>
    <div class="yonetim-cark__pair">
        <div class="form-group">
            <label for="<?= e($idPrefix) ?>_renk">Renk</label>
            <input class="yonetim-cark__color" id="<?= e($idPrefix) ?>_renk" name="renk" type="color" value="<?= e($renk) ?>">
        </div>
        <div class="form-group">
            <label for="<?= e($idPrefix) ?>_sira">Sıra</label>
            <input class="crm-input" id="<?= e($idPrefix) ?>_sira" name="sira" type="number" value="<?= (int) ($row['sira'] ?? 0) ?>">
        </div>
    </div>
    <div class="form-group">
        <label for="<?= e($idPrefix) ?>_agirlik">Şans ağırlığı</label>
        <input class="crm-input" id="<?= e($idPrefix) ?>_agirlik" name="agirlik" type="number" min="1" max="20" value="<?= (int) ($row['agirlik'] ?? 1) ?>">
    </div>
    <div class="form-group">
        <label for="<?= e($idPrefix) ?>_aciklama">Açıklama</label>
        <input class="crm-input" id="<?= e($idPrefix) ?>_aciklama" name="aciklama" maxlength="240" value="<?= e((string) ($row['aciklama'] ?? '')) ?>" placeholder="Kupon detayında görünür">
    </div>
    <div class="form-group" data-cark-prize>
        <span class="yonetim-cark__label">Geçerli işletmeler</span>
        <?php if (!$carkIsletmeler): ?>
            <p class="muted">İşletme yok. Dilim tüm siparişlerde geçerli olur.</p>
        <?php else: ?>
            <div class="yonetim-cark__biz">
                <?php foreach ($carkIsletmeler as $isletme): ?>
                    <?php $iid = (int) $isletme['id']; ?>
                    <label class="check-inline">
                        <input type="checkbox" name="isletme_ids[]" value="<?= $iid ?>" <?= isset($secili[$iid]) ? 'checked' : '' ?>>
                        <?= e((string) $isletme['isletme_adi']) ?>
                    </label>
                <?php endforeach; ?>
            </div>
            <p class="muted">Hiçbiri seçilmezse tüm işletmelerde geçer.</p>
        <?php endif; ?>
    </div>
    <label class="check-inline">
        <input type="checkbox" name="aktif" value="1" <?= (int) ($row['aktif'] ?? 1) === 1 ? 'checked' : '' ?>>
        Çarkta görünsün
    </label>
    <?php
};

$pageTitle = 'Özet';
$yonetimNav = 'ozet';
require __DIR__ . '/../../includes/yonetim_header.php';
?>

<div class="yonetim-home">
    <aside class="panel yonetim-cark" aria-label="İndirim çarkı">
        <div class="yonetim-cark__head">
            <div>
                <h2>İndirim çarkı</h2>
                <p class="muted"><?= count($carkAktif) ?> dilim görünüyor</p>
            </div>
            <button type="button" class="btn btn-primary btn-sm" id="carkEkleBtn">Dilim ekle</button>
        </div>

        <div class="wheel-stage yonetim-cark__stage" aria-hidden="true">
            <div class="wheel-pointer"></div>
            <div class="wheel-disk" style="background: conic-gradient(<?= e($carkConic) ?>);">
                <?php foreach ($carkAktif as $i => $dilim): ?>
                    <?php
                    $angle = (($i + 0.5) / $carkN) * 360;
                    $label = kupon_etiket_metni($dilim);
                    $isLight = renk_acik_mi((string) $dilim['renk']);
                    ?>
                    <span class="wheel-label<?= $isLight ? ' wheel-label--dark' : '' ?>" style="--a: <?= e((string) $angle) ?>deg"><?= e($label) ?></span>
                <?php endforeach; ?>
                <div class="wheel-hub">HG</div>
            </div>
        </div>

        <form method="post" class="yonetim-cark__form" id="carkEkleForm" hidden>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="cark_ekle">
            <p class="yonetim-cark__form-title">Yeni dilim</p>
            <?php
            $carkFormAlan([
                'etiket' => '',
                'tip' => 'yuzde',
                'deger' => 10,
                'min_sepet' => 150,
                'renk' => '#ff6a00',
                'sira' => $carkSonrakiSira,
                'agirlik' => 1,
                'aciklama' => '',
                'aktif' => 1,
                'isletme_ids' => null,
            ], 'cark_yeni');
            ?>
            <button class="btn btn-primary btn-sm" type="submit">Ekle</button>
        </form>

        <?php if (!$carkDilimler): ?>
            <p class="muted">Çarkta dilim yok.</p>
        <?php else: ?>
            <ul class="yonetim-cark__list">
                <?php foreach ($carkDilimler as $dilim): ?>
                    <?php
                    $did = (int) $dilim['id'];
                    $aktif = (int) $dilim['aktif'] === 1;
                    $tip = (string) $dilim['tip'];
                    $seciliAd = $tip === 'bos'
                        ? 'Ödül yok'
                        : implode(', ', kupon_isletme_adlari($pdo, kupon_isletme_ids($dilim['isletme_ids'] ?? null)));
                    ?>
                    <li class="yonetim-cark__item<?= $aktif ? '' : ' is-off' ?>">
                        <div class="yonetim-cark__row">
                            <span class="yonetim-cark__swatch" style="background: <?= e((string) $dilim['renk']) ?>"></span>
                            <div class="yonetim-cark__copy">
                                <strong><?= e(kupon_etiket_metni($dilim)) ?></strong>
                                <span>
                                    <?= e($carkTipLabel($tip)) ?>
                                    <?php if ($tip !== 'bos'): ?>
                                        · <?= e($seciliAd) ?>
                                    <?php endif; ?>
                                    · şans <?= (int) $dilim['agirlik'] ?>
                                    <?= $aktif ? '' : ' · gizli' ?>
                                </span>
                            </div>
                            <div class="yonetim-cark__actions">
                                <button type="button" class="btn btn-ghost btn-sm" data-cark-edit>Düzenle</button>
                                <form method="post" onsubmit="return confirm('Bu dilim çarktan silinsin mi?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="cark_sil">
                                    <input type="hidden" name="id" value="<?= $did ?>">
                                    <button class="btn btn-ghost btn-sm" type="submit">Sil</button>
                                </form>
                            </div>
                        </div>
                        <form method="post" class="yonetim-cark__form" data-cark-panel hidden>
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="cark_guncelle">
                            <input type="hidden" name="id" value="<?= $did ?>">
                            <?php $carkFormAlan($dilim, 'cark_' . $did); ?>
                            <button class="btn btn-primary btn-sm" type="submit">Kaydet</button>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </aside>

    <div class="yonetim-home__main">
<p class="crm-lead">
    Platform kazancı; işletmelerin ödediği komisyon, ödeme kesintisi ve kurye ücretleridir.
    Bekleyen işletmeleri onaylamak için
    <a href="<?= e(url('/pages/yonetim/isletmeler.php')) ?>">İşletmeler</a> sayfasına git.
</p>

<div class="yonetim-stats">
    <a class="yonetim-stat" href="<?= e(url('/pages/yonetim/isletmeler.php')) ?>">
        <small>İşletme</small>
        <strong><?= (int) $stats['isletme'] ?></strong>
        <span><?= (int) $stats['isletme_aktif'] ?> aktif · <?= (int) $stats['isletme_beklemede'] ?> bekleyen</span>
    </a>
    <a class="yonetim-stat" href="<?= e(url('/pages/yonetim/musteriler.php')) ?>">
        <small>Müşteri</small>
        <strong><?= (int) $stats['musteri'] ?></strong>
        <span>Kayıtlı hesap</span>
    </a>
    <a class="yonetim-stat" href="<?= e(url('/pages/yonetim/siparisler.php')) ?>">
        <small>Sipariş</small>
        <strong><?= (int) $stats['siparis'] ?></strong>
        <span>Toplam adet</span>
    </a>
    <div class="yonetim-stat yonetim-stat--accent">
        <small>Platform cirosu</small>
        <strong><?= e(money($stats['ciro'])) ?></strong>
        <span>
            Onaylı işletme ödemeleri
            <?php if ($stats['odeme_bekleyen'] > 0): ?>
                · Bekleyen <?= e(money($stats['odeme_bekleyen'])) ?>
            <?php endif; ?>
        </span>
    </div>
</div>

<div class="yonetim-stats yonetim-stats--2" style="margin-top:0.85rem">
    <a class="yonetim-stat yonetim-stat--due" href="<?= e(url('/pages/yonetim/muhasebe.php?sekme=alinacak')) ?>">
        <small>Alınacak ödemeler</small>
        <strong><?= e(money((float) $alinacak['toplam_alinacak'])) ?></strong>
        <span>
            <?= (int) $alinacak['isletme_adet'] ?> işletme
            <?php if ((float) $alinacak['toplam_bekleyen'] > 0): ?>
                · Onay bekleyen <?= e(money((float) $alinacak['toplam_bekleyen'])) ?>
            <?php endif; ?>
            · Muhasebe →
        </span>
    </a>
    <a class="yonetim-stat" href="<?= e(url('/pages/yonetim/muhasebe.php?sekme=hareketler')) ?>">
        <small>Muhasebe</small>
        <strong><?= e(money($stats['ciro'])) ?></strong>
        <span>Ciro · borç · havale onayı →</span>
    </a>
</div>

<div class="panel crm-panel" style="margin-top:1.25rem">
    <div class="crm-panel__head-row">
        <h2 class="crm-panel__title" style="margin:0">Alınacak ödemeler</h2>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('/pages/yonetim/muhasebe.php?sekme=alinacak')) ?>">Muhasebe</a>
    </div>
    <?php
    $alinacakOnizleme = array_slice($alinacak['satirlar'], 0, 6);
    ?>
    <?php if (!$alinacakOnizleme): ?>
        <p class="muted" style="margin:0.75rem 0 0">Alınacak ödeme yok.</p>
    <?php else: ?>
        <div class="crm-table-wrap" style="margin-top:0.85rem">
            <table class="crm-table">
                <thead>
                <tr>
                    <th>İşletme</th>
                    <th>Kalan borç</th>
                    <th>Bekleyen</th>
                    <th>Kesinti / Ödenen</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($alinacakOnizleme as $row): ?>
                    <tr>
                        <td><strong><?= e((string) $row['isletme_adi']) ?></strong></td>
                        <td><strong><?= e(money((float) $row['kalan'])) ?></strong></td>
                        <td>
                            <?php if ((float) $row['bekleyen'] > 0): ?>
                                <?= e(money((float) $row['bekleyen'])) ?>
                            <?php else: ?>
                                <span class="muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="muted" style="font-size:0.82rem">
                            <?= e(money((float) $row['kesinti'])) ?> / <?= e(money((float) $row['odenen'])) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="panel crm-panel" style="margin-top:1.25rem">
    <div class="crm-panel__head-row">
        <h2 class="crm-panel__title" style="margin:0">Son platform ödemeleri</h2>
    </div>
    <?php if (!$sonOdemeler): ?>
        <p class="muted" style="margin:0.75rem 0 0">Henüz işletme ödemesi yok.</p>
    <?php else: ?>
        <div class="crm-table-wrap" style="margin-top:0.85rem">
            <table class="crm-table">
                <thead>
                <tr>
                    <th>#</th>
                    <th>İşletme</th>
                    <th>Tutar</th>
                    <th>Yöntem</th>
                    <th>Durum</th>
                    <th>Tarih</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($sonOdemeler as $od): ?>
                    <?php
                    $d = (string) $od['durum'];
                    $badge = match ($d) {
                        'onaylandi' => 'teslim',
                        'beklemede' => 'beklemede',
                        default => 'iptal',
                    };
                    $dLabel = match ($d) {
                        'onaylandi' => 'Onaylandı',
                        'beklemede' => 'Onay bekliyor',
                        'reddedildi' => 'Reddedildi',
                        default => $d,
                    };
                    ?>
                    <tr>
                        <td>#<?= (int) $od['id'] ?></td>
                        <td><strong><?= e((string) $od['isletme_adi']) ?></strong></td>
                        <td><?= e(money((float) $od['tutar'])) ?></td>
                        <td>
                            <?= e($odemeYontemLabel((string) $od['yontem'])) ?>
                            <?php if (!empty($od['referans'])): ?>
                                <small class="muted"> · <?= e((string) $od['referans']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge badge-<?= e($badge) ?>"><?= e($dLabel) ?></span></td>
                        <td class="muted"><?= e(date('d.m.Y H:i', strtotime((string) $od['created_at']))) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="panel crm-panel" style="margin-top:1.25rem">
    <div class="crm-panel__head-row">
        <h2 class="crm-panel__title" style="margin:0">Son siparişler</h2>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('/pages/yonetim/siparisler.php')) ?>">Tümü</a>
    </div>
    <?php if (!$sonSiparisler): ?>
        <p class="muted" style="margin:0.75rem 0 0">Henüz sipariş yok.</p>
    <?php else: ?>
        <div class="crm-table-wrap" style="margin-top:0.85rem">
            <table class="crm-table">
                <thead>
                <tr>
                    <th>#</th>
                    <th>İşletme</th>
                    <th>Müşteri</th>
                    <th>Tutar</th>
                    <th>Durum</th>
                    <th>Tarih</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($sonSiparisler as $s): ?>
                    <?php
                    $durum = (string) $s['durum'];
                    if ($durum === 'beklemede') {
                        $durum = 'hazirlaniyor';
                    }
                    ?>
                    <tr>
                        <td>#<?= (int) $s['id'] ?></td>
                        <td><strong><?= e((string) $s['isletme_adi']) ?></strong></td>
                        <td><?= e((string) $s['musteri_ad']) ?></td>
                        <td><?= e(money((float) $s['toplam'])) ?></td>
                        <td><span class="badge badge-<?= e($durum) ?>"><?= e(durum_label($durum)) ?></span></td>
                        <td class="muted"><?= e(date('d.m.Y H:i', strtotime((string) $s['created_at']))) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

    </div>
</div>

<script>
(function () {
    const root = document.querySelector('.yonetim-cark');
    if (!root) return;

    const ekleBtn = document.getElementById('carkEkleBtn');
    const ekleForm = document.getElementById('carkEkleForm');
    if (ekleBtn && ekleForm) {
        ekleBtn.addEventListener('click', function () {
            ekleForm.hidden = !ekleForm.hidden;
            ekleBtn.textContent = ekleForm.hidden ? 'Dilim ekle' : 'Vazgeç';
            if (!ekleForm.hidden) {
                const input = ekleForm.querySelector('input[name="etiket"]');
                if (input) input.focus();
            }
        });
    }

    root.querySelectorAll('[data-cark-edit]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const item = btn.closest('.yonetim-cark__item');
            const panel = item ? item.querySelector('[data-cark-panel]') : null;
            if (!panel) return;
            panel.hidden = !panel.hidden;
            btn.textContent = panel.hidden ? 'Düzenle' : 'Kapat';
        });
    });

    const syncTip = function (form) {
        const tip = form.querySelector('[data-cark-tip]');
        if (!tip) return;
        const bos = tip.value === 'bos';
        form.querySelectorAll('[data-cark-prize]').forEach(function (el) {
            el.hidden = bos;
        });
    };

    root.querySelectorAll('form').forEach(function (form) {
        const tip = form.querySelector('[data-cark-tip]');
        if (!tip) return;
        tip.addEventListener('change', function () { syncTip(form); });
        syncTip(form);
    });
})();
</script>

<?php require __DIR__ . '/../../includes/yonetim_footer.php'; ?>

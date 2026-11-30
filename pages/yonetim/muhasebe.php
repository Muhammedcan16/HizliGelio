<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('yonetici');

$sekme = (string) ($_GET['sekme'] ?? 'takip');
if (!in_array($sekme, ['takip', 'alinacak', 'odenecek', 'kuryego', 'bekleyen', 'hareketler'], true)) {
    $sekme = 'takip';
}
$detayId = (int) ($_GET['isletme_id'] ?? 0);

$odemeYontemLabel = static function (string $y): string {
    return match ($y) {
        'havale_eft' => 'Havale / EFT',
        'kredi_karti' => 'Kredi kartı',
        default => $y,
    };
};

$parseTutar = static function (string $tutarIn): float {
    $tutarIn = trim($tutarIn);
    if (preg_match('/^\d{1,3}(\.\d{3})*,\d{1,2}$/', $tutarIn)) {
        return round((float) str_replace(['.', ','], ['', '.'], $tutarIn), 2);
    }
    return round((float) str_replace(',', '.', $tutarIn), 2);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $backSekme = (string) ($_POST['redirect_sekme'] ?? 'bekleyen');
    if (!in_array($backSekme, ['takip', 'alinacak', 'odenecek', 'kuryego', 'bekleyen', 'hareketler'], true)) {
        $backSekme = 'bekleyen';
    }
    $backIsletme = (int) ($_POST['redirect_isletme_id'] ?? 0);
    $back = '/pages/yonetim/muhasebe.php?sekme=' . urlencode($backSekme);
    if ($backIsletme > 0) {
        $back .= '&isletme_id=' . $backIsletme;
    }

    if ($action === 'aktarim_kaydet') {
        $isletmeId = (int) ($_POST['isletme_id'] ?? 0);
        $tutar = $parseTutar((string) ($_POST['tutar'] ?? ''));
        $yontem = (string) ($_POST['yontem'] ?? 'havale_eft');
        $referans = trim((string) ($_POST['referans'] ?? ''));
        $notlar = trim((string) ($_POST['notlar'] ?? ''));
        if (!in_array($yontem, ['havale_eft', 'kredi_karti'], true)) {
            $yontem = 'havale_eft';
        }

        $detay = $isletmeId > 0 ? yonetim_isletme_mutabakat_detay($pdo, $isletmeId) : null;
        if (!$detay) {
            flash('error', 'İşletme bulunamadı.');
            redirect('/pages/yonetim/muhasebe.php?sekme=takip');
        }

        $kalan = (float) $detay['kalan_verilecek'];
        if ($kalan <= 0) {
            flash('info', 'Bu işletmeye aktarılacak kalan tutar yok.');
        } elseif ($tutar < 1) {
            flash('error', 'Aktarım tutarı en az 1,00 ₺ olmalı.');
        } elseif ($tutar > $kalan + 0.001) {
            flash('error', 'Tutar kalan verilecekten (' . money($kalan) . ') fazla olamaz.');
        } elseif ($yontem === 'havale_eft' && $referans === '') {
            flash('error', 'Havale / EFT için referans zorunlu.');
        } else {
            ensure_isletme_odeme_aktarimlari_table($pdo);
            $pdo->prepare(
                'INSERT INTO isletme_odeme_aktarimlari (isletme_id, tutar, yontem, referans, notlar, durum)
                 VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([
                $isletmeId,
                $tutar,
                $yontem,
                $referans !== '' ? $referans : null,
                $notlar !== '' ? $notlar : null,
                'onaylandi',
            ]);
            flash('success', money($tutar) . ' işletmeye aktarıldı olarak kaydedildi.');
        }
        redirect('/pages/yonetim/muhasebe.php?sekme=takip&isletme_id=' . $isletmeId);
    }

    $odemeId = (int) ($_POST['odeme_id'] ?? 0);
    if ($odemeId < 1 || !in_array($action, ['onayla', 'reddet'], true)) {
        flash('error', 'Geçersiz işlem.');
        redirect($back);
    }

    try {
        $stmt = $pdo->prepare(
            'SELECT id, durum FROM isletme_borc_odemeleri WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$odemeId]);
        $odeme = $stmt->fetch();
        if (!$odeme) {
            flash('error', 'Ödeme kaydı bulunamadı.');
            redirect($back);
        }
        if ((string) $odeme['durum'] !== 'beklemede') {
            flash('info', 'Bu ödeme zaten işlenmiş.');
            redirect($back);
        }

        $yeniDurum = $action === 'onayla' ? 'onaylandi' : 'reddedildi';
        $pdo->prepare(
            'UPDATE isletme_borc_odemeleri SET durum = ? WHERE id = ? AND durum = ?'
        )->execute([$yeniDurum, $odemeId, 'beklemede']);

        flash(
            'success',
            $action === 'onayla'
                ? ('Ödeme #' . $odemeId . ' onaylandı. Platform cirosuna eklendi.')
                : ('Ödeme #' . $odemeId . ' reddedildi.')
        );
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
    }
    redirect($back);
}

$mutabakat = yonetim_isletme_mutabakat($pdo);
$alinacak = yonetim_alinacak_odemeler($pdo);
$odenecek = yonetim_kart_isletmeye_odenecek($pdo);
$kuryegoOdeme = ($sekme === 'kuryego') ? yonetim_kuryego_kurye_odemeleri(200) : null;
$detay = ($sekme === 'takip' && $detayId > 0) ? yonetim_isletme_mutabakat_detay($pdo, $detayId) : null;

if ($sekme === 'kuryego') {
    kuryego_sync_open_orders($pdo, 25);
}

try {
    $ciro = (float) $pdo->query(
        "SELECT COALESCE(SUM(tutar), 0) FROM isletme_borc_odemeleri WHERE durum = 'onaylandi'"
    )->fetchColumn();
} catch (Throwable $e) {
    $ciro = 0.0;
}

$bekleyenOdemeler = [];
$hareketler = [];
try {
    $bekleyenOdemeler = $pdo->query(
        "SELECT o.*, i.isletme_adi
         FROM isletme_borc_odemeleri o
         JOIN isletmeler i ON i.id = o.isletme_id
         WHERE o.durum = 'beklemede'
         ORDER BY o.created_at ASC, o.id ASC"
    )->fetchAll();

    $hareketler = $pdo->query(
        "SELECT o.*, i.isletme_adi
         FROM isletme_borc_odemeleri o
         JOIN isletmeler i ON i.id = o.isletme_id
         ORDER BY o.created_at DESC, o.id DESC
         LIMIT 50"
    )->fetchAll();
} catch (Throwable $e) {
    $bekleyenOdemeler = [];
    $hareketler = [];
}

$pageTitle = 'Muhasebe';
$yonetimNav = 'muhasebe';
require __DIR__ . '/../../includes/yonetim_header.php';
?>

<p class="crm-lead">
    İşletme bazlı mutabakat: <strong>alınacak</strong> (nakit/kapıda POS platform payı) ve
    <strong>verilecek</strong> (online kart neti). Kart siparişinde kesintiler kaynakta düşülür;
    kalan işletmeye aktarılır. Detay için işletme satırına tıkla.
</p>

<div class="yonetim-stats">
    <div class="yonetim-stat yonetim-stat--accent">
        <small>Platform cirosu</small>
        <strong><?= e(money($ciro)) ?></strong>
        <span>Onaylı işletme borç ödemeleri</span>
    </div>
    <a class="yonetim-stat yonetim-stat--due" href="<?= e(url('/pages/yonetim/muhasebe.php?sekme=takip')) ?>">
        <small>Alınacak</small>
        <strong><?= e(money((float) $mutabakat['toplam_alinacak'])) ?></strong>
        <span><?= (int) $mutabakat['isletme_adet'] ?> işletme</span>
    </a>
    <a class="yonetim-stat" href="<?= e(url('/pages/yonetim/muhasebe.php?sekme=takip')) ?>">
        <small>Kalan verilecek</small>
        <strong><?= e(money((float) $mutabakat['toplam_kalan_verilecek'])) ?></strong>
        <span>Brüt <?= e(money((float) $mutabakat['toplam_verilecek'])) ?> · aktarılan <?= e(money((float) $mutabakat['toplam_aktarilan'])) ?></span>
    </a>
    <a class="yonetim-stat" href="<?= e(url('/pages/yonetim/muhasebe.php?sekme=bekleyen')) ?>">
        <small>Onay bekleyen</small>
        <strong><?= e(money((float) $alinacak['toplam_bekleyen'])) ?></strong>
        <span><?= count($bekleyenOdemeler) ?> havale bildirimi</span>
    </a>
</div>

<div class="crm-period-tabs crm-period-tabs--compact" style="margin:1.15rem 0 1rem">
    <?php
    $tabs = [
        'takip' => 'İşletme takibi',
        'alinacak' => 'Alınacak borçlar',
        'odenecek' => 'Verilecek (kart)',
        'kuryego' => 'KuryeGO ödemeleri',
        'bekleyen' => 'Onay bekleyen',
        'hareketler' => 'Borç hareketleri',
    ];
    foreach ($tabs as $key => $label):
        $href = url('/pages/yonetim/muhasebe.php?sekme=' . $key);
        ?>
        <a class="crm-period-tab<?= $sekme === $key ? ' is-active' : '' ?>" href="<?= e($href) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<?php if ($sekme === 'takip' && $detay): ?>
    <p style="margin:0 0 0.85rem">
        <a class="btn btn-ghost btn-sm" href="<?= e(url('/pages/yonetim/muhasebe.php?sekme=takip')) ?>">← Tüm işletmeler</a>
    </p>

    <div class="panel crm-panel">
        <h2 class="crm-panel__title"><?= e((string) $detay['isletme_adi']) ?></h2>
        <p class="muted" style="margin:0.35rem 0 0">
            #<?= (int) $detay['id'] ?> · <?= e((string) $detay['durum']) ?> ·
            Komisyon %<?= e(rtrim(rtrim(number_format(((float) $detay['oranlar']['komisyon']) * 100, 2, ',', ''), '0'), ',')) ?> ·
            Ödeme %<?= e(rtrim(rtrim(number_format(((float) $detay['oranlar']['odeme']) * 100, 2, ',', ''), '0'), ',')) ?> ·
            KuryeGO <?= e(money((float) $detay['oranlar']['kurye'])) ?>
        </p>

        <div class="crm-kart-kar crm-kart-kar--yonetim">
            <dl class="crm-kart-kar__grid">
                <div>
                    <dt>Alınacak (borç)</dt>
                    <dd><?= e(money((float) $detay['alinacak'])) ?></dd>
                </div>
                <div>
                    <dt>Kart brüt verilecek</dt>
                    <dd><?= e(money((float) $detay['verilecek_brut'])) ?></dd>
                </div>
                <div>
                    <dt>Aktarılan</dt>
                    <dd><?= e(money((float) $detay['aktarilan'])) ?></dd>
                </div>
                <div>
                    <dt>Kalan verilecek</dt>
                    <dd><?= e(money((float) $detay['kalan_verilecek'])) ?></dd>
                </div>
                <div class="crm-kart-kar__result<?= ((float) $detay['net'] < 0) ? ' is-neg' : '' ?>">
                    <dt>Net pozisyon</dt>
                    <dd><?= e(money((float) $detay['net'])) ?></dd>
                </div>
            </dl>
            <p class="crm-kart-kar__meta muted">
                Net &gt; 0: platform işletmeye borçlu · Net &lt; 0: işletme platforma borçlu
                (kalan verilecek − alınacak).
            </p>
        </div>
    </div>

    <?php if ((float) $detay['kalan_verilecek'] > 0): ?>
        <div class="panel crm-panel" style="margin-top:1rem">
            <h2 class="crm-panel__title">İşletmeye aktarım kaydı</h2>
            <p class="muted" style="margin:0.35rem 0 0.85rem">
                Online kart netini işletmeye havale/EFT ile gönderdiğinde buraya kaydet.
                Kalan: <strong><?= e(money((float) $detay['kalan_verilecek'])) ?></strong>
            </p>
            <form method="post" class="crm-form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="aktarim_kaydet">
                <input type="hidden" name="isletme_id" value="<?= (int) $detay['id'] ?>">
                <label>
                    <span>Tutar</span>
                    <input class="crm-input" type="text" name="tutar" required
                           value="<?= e(number_format((float) $detay['kalan_verilecek'], 2, ',', '.')) ?>">
                </label>
                <label>
                    <span>Yöntem</span>
                    <select class="crm-input" name="yontem">
                        <option value="havale_eft">Havale / EFT</option>
                        <option value="kredi_karti">Kredi kartı</option>
                    </select>
                </label>
                <label>
                    <span>Referans / dekont</span>
                    <input class="crm-input" type="text" name="referans" required placeholder="Dekont no">
                </label>
                <label>
                    <span>Not</span>
                    <input class="crm-input" type="text" name="notlar" placeholder="İsteğe bağlı">
                </label>
                <div class="crm-form-grid__actions">
                    <button class="btn btn-primary" type="submit" data-confirm="Aktarımı kaydet?">Aktarıldı olarak kaydet</button>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <div class="crm-split" style="margin-top:1rem;align-items:start">
        <div class="panel crm-panel">
            <h2 class="crm-panel__title">Alınacak · Nakit / kapıda POS kesintileri</h2>
            <p class="muted" style="margin:0.35rem 0 0.75rem">
                Kesinti <?= e(money((float) $detay['borc']['kesinti'])) ?> ·
                Ödenen <?= e(money((float) $detay['borc']['odenen'])) ?> ·
                Kalan <?= e(money((float) $detay['alinacak'])) ?>
            </p>
            <?php if (!$detay['borc_kalemler']): ?>
                <p class="muted" style="margin:0">Bu işletmede borç oluşturan sipariş yok.</p>
            <?php else: ?>
                <div class="crm-ledger">
                    <?php foreach ($detay['borc_kalemler'] as $row): ?>
                        <div class="crm-ledger__row crm-ledger__row--<?= e((string) $row['tip']) ?>">
                            <div>
                                <strong><?= e((string) $row['kategori']) ?></strong>
                                <small>
                                    <?= e(date('d.m.Y', strtotime((string) $row['tarih']))) ?>
                                    <?php if (($row['aciklama'] ?? '') !== ''): ?>
                                        · <?= e((string) $row['aciklama']) ?>
                                    <?php endif; ?>
                                </small>
                            </div>
                            <div class="crm-ledger__right">
                                <em><?= ((string) $row['tip'] === 'gider' ? '−' : '+') . e(money((float) $row['tutar'])) ?></em>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ($detay['borc_odemeler']): ?>
                <h3 class="crm-panel__subtitle">Borç ödemeleri</h3>
                <div class="crm-table-wrap">
                    <table class="crm-table">
                        <thead>
                        <tr>
                            <th>#</th>
                            <th>Tutar</th>
                            <th>Yöntem</th>
                            <th>Durum</th>
                            <th>Tarih</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($detay['borc_odemeler'] as $od): ?>
                            <tr>
                                <td>#<?= (int) $od['id'] ?></td>
                                <td><?= e(money((float) $od['tutar'])) ?></td>
                                <td>
                                    <?= e($odemeYontemLabel((string) $od['yontem'])) ?>
                                    <?php if (!empty($od['referans'])): ?>
                                        <small class="muted"> · <?= e((string) $od['referans']) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?= e((string) $od['durum']) ?></td>
                                <td class="muted"><?= e(date('d.m.Y H:i', strtotime((string) $od['created_at']))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <div class="panel crm-panel">
            <h2 class="crm-panel__title">Verilecek · Online kredi kartı</h2>
            <p class="muted" style="margin:0.35rem 0 0.75rem">
                Müşteri <?= e(money((float) $detay['kart']['toplam_musteri'])) ?> −
                kom. <?= e(money((float) $detay['kart']['toplam_komisyon'])) ?> −
                ödeme <?= e(money((float) $detay['kart']['toplam_odeme'])) ?> −
                kurye <?= e(money((float) $detay['kart']['toplam_kurye'])) ?>
                = <strong><?= e(money((float) $detay['verilecek_brut'])) ?></strong>
            </p>
            <?php if (!$detay['kart']['satirlar']): ?>
                <p class="muted" style="margin:0">Online kart siparişi yok.</p>
            <?php else: ?>
                <div class="crm-table-wrap">
                    <table class="crm-table">
                        <thead>
                        <tr>
                            <th>Sipariş</th>
                            <th>Müşteri</th>
                            <th>Kesinti</th>
                            <th>İşletmeye</th>
                            <th>Tarih</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($detay['kart']['satirlar'] as $row): ?>
                            <tr>
                                <td>#<?= (int) $row['siparis_id'] ?></td>
                                <td><?= e(money((float) $row['musteri'])) ?></td>
                                <td class="muted" style="font-size:0.82rem;white-space:nowrap">
                                    −<?= e(money((float) $row['komisyon'])) ?>
                                    · −<?= e(money((float) $row['odeme'])) ?>
                                    <?php if ((float) $row['kurye'] > 0): ?>
                                        · −<?= e(money((float) $row['kurye'])) ?>
                                    <?php endif; ?>
                                </td>
                                <td><strong><?= e(money((float) $row['isletmeye'])) ?></strong></td>
                                <td class="muted"><?= e(date('d.m.Y H:i', strtotime((string) $row['tarih']))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <?php if ($detay['aktarimlar']): ?>
                <h3 class="crm-panel__subtitle">Aktarım kayıtları</h3>
                <div class="crm-table-wrap">
                    <table class="crm-table">
                        <thead>
                        <tr>
                            <th>#</th>
                            <th>Tutar</th>
                            <th>Yöntem</th>
                            <th>Durum</th>
                            <th>Tarih</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($detay['aktarimlar'] as $od): ?>
                            <tr>
                                <td>#<?= (int) $od['id'] ?></td>
                                <td><?= e(money((float) $od['tutar'])) ?></td>
                                <td>
                                    <?= e($odemeYontemLabel((string) $od['yontem'])) ?>
                                    <?php if (!empty($od['referans'])): ?>
                                        <small class="muted"> · <?= e((string) $od['referans']) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?= e((string) $od['durum']) ?></td>
                                <td class="muted"><?= e(date('d.m.Y H:i', strtotime((string) $od['created_at']))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

<?php elseif ($sekme === 'takip'): ?>
    <div class="panel crm-panel">
        <h2 class="crm-panel__title">İşletme bazlı mutabakat</h2>
        <p class="muted" style="margin:0.35rem 0 0">
            Her satırda işletmeden alınacak borç ve online karttan işletmeye verilecek net görünür.
            Satıra tıklayarak sipariş kırılımını ve aktarım kaydını aç.
        </p>
        <?php if (!$mutabakat['satirlar']): ?>
            <p class="muted" style="margin:0.85rem 0 0">Takip edilecek mutabakat kaydı yok.</p>
        <?php else: ?>
            <div class="crm-table-wrap" style="margin-top:0.85rem">
                <table class="crm-table crm-table--clickable">
                    <thead>
                    <tr>
                        <th>İşletme</th>
                        <th>Alınacak</th>
                        <th>Kart neti</th>
                        <th>Aktarılan</th>
                        <th>Kalan verilecek</th>
                        <th>Net</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($mutabakat['satirlar'] as $row): ?>
                        <?php
                        $href = url('/pages/yonetim/muhasebe.php?sekme=takip&isletme_id=' . (int) $row['id']);
                        $net = (float) $row['net'];
                        ?>
                        <tr class="crm-row-link" onclick="location.href='<?= e($href) ?>'" style="cursor:pointer">
                            <td>
                                <strong><?= e((string) $row['isletme_adi']) ?></strong>
                                <small class="muted" style="display:block">
                                    #<?= (int) $row['id'] ?>
                                    <?php if ((int) $row['kart_siparis'] > 0): ?>
                                        · <?= (int) $row['kart_siparis'] ?> kart sipariş
                                    <?php endif; ?>
                                    <?php if ((float) $row['borc_bekleyen'] > 0): ?>
                                        · bekleyen borç <?= e(money((float) $row['borc_bekleyen'])) ?>
                                    <?php endif; ?>
                                </small>
                            </td>
                            <td>
                                <?php if ((float) $row['alinacak'] > 0): ?>
                                    <strong class="crm-amt-due"><?= e(money((float) $row['alinacak'])) ?></strong>
                                    <small class="muted" style="display:block;font-size:0.75rem">
                                        Kom. <?= e(money((float) $row['borc_komisyon'])) ?>
                                        · Kur. <?= e(money((float) $row['borc_kurye'])) ?>
                                    </small>
                                <?php else: ?>
                                    <span class="muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ((float) $row['verilecek_brut'] > 0): ?>
                                    <?= e(money((float) $row['verilecek_brut'])) ?>
                                    <small class="muted" style="display:block;font-size:0.75rem">
                                        Müş. <?= e(money((float) $row['kart_musteri'])) ?>
                                        − <?= e(money((float) $row['kart_komisyon'] + (float) $row['kart_odeme'] + (float) $row['kart_kurye'])) ?>
                                    </small>
                                <?php else: ?>
                                    <span class="muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td><?= (float) $row['aktarilan'] > 0 ? e(money((float) $row['aktarilan'])) : '<span class="muted">—</span>' ?></td>
                            <td>
                                <?php if ((float) $row['kalan_verilecek'] > 0): ?>
                                    <strong class="crm-amt-pay"><?= e(money((float) $row['kalan_verilecek'])) ?></strong>
                                <?php else: ?>
                                    <span class="muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong class="<?= $net < 0 ? 'crm-amt-due' : ($net > 0 ? 'crm-amt-pay' : '') ?>">
                                    <?= e(money($net)) ?>
                                </strong>
                            </td>
                            <td><a class="btn btn-ghost btn-sm" href="<?= e($href) ?>" onclick="event.stopPropagation()">Detay</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

<?php elseif ($sekme === 'alinacak'): ?>
    <div class="panel crm-panel">
        <h2 class="crm-panel__title">İşletme bazlı alınacak ödemeler</h2>
        <p class="muted" style="margin:0.35rem 0 0">Nakit / kapıda POS siparişlerinden doğan platform payı (komisyon + KuryeGO).</p>
        <?php if (!$alinacak['satirlar']): ?>
            <p class="muted" style="margin:0.75rem 0 0">Alınacak ödeme yok — borçlar kapanmış.</p>
        <?php else: ?>
            <div class="crm-table-wrap" style="margin-top:0.85rem">
                <table class="crm-table">
                    <thead>
                    <tr>
                        <th>İşletme</th>
                        <th>Kesinti</th>
                        <th>Onaylı ödenen</th>
                        <th>Bekleyen</th>
                        <th>Kalan borç</th>
                        <th>Detay</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($alinacak['satirlar'] as $row): ?>
                        <tr>
                            <td>
                                <strong><?= e((string) $row['isletme_adi']) ?></strong>
                                <small class="muted" style="display:block">
                                    #<?= (int) $row['id'] ?> · <?= e((string) $row['durum']) ?>
                                </small>
                            </td>
                            <td><?= e(money((float) $row['kesinti'])) ?></td>
                            <td class="crm-debt__paid"><?= e(money((float) $row['odenen'])) ?></td>
                            <td>
                                <?php if ((float) $row['bekleyen'] > 0): ?>
                                    <?= e(money((float) $row['bekleyen'])) ?>
                                <?php else: ?>
                                    <span class="muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td><strong><?= e(money((float) $row['kalan'])) ?></strong></td>
                            <td>
                                <a class="btn btn-ghost btn-sm" href="<?= e(url('/pages/yonetim/muhasebe.php?sekme=takip&isletme_id=' . (int) $row['id'])) ?>">Takip</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

<?php elseif ($sekme === 'odenecek'): ?>
    <div class="panel crm-panel">
        <h2 class="crm-panel__title">Online kredi kartı · İşletme özeti</h2>
        <p class="muted" style="margin:0.35rem 0 0">
            Müşteri ödemesinden komisyon + ödeme altyapısı + (varsa) KuryeGO düşülür; kalan işletmeye verilir.
        </p>

        <div class="crm-kart-kar crm-kart-kar--yonetim">
            <dl class="crm-kart-kar__grid">
                <div>
                    <dt>Müşteri ödemesi</dt>
                    <dd><?= e(money((float) $odenecek['toplam_musteri'])) ?></dd>
                </div>
                <div>
                    <dt>Komisyon</dt>
                    <dd>−<?= e(money((float) $odenecek['toplam_komisyon'])) ?></dd>
                </div>
                <div>
                    <dt>Ödeme altyapısı</dt>
                    <dd>−<?= e(money((float) $odenecek['toplam_odeme'])) ?></dd>
                </div>
                <div>
                    <dt>KuryeGO</dt>
                    <dd>−<?= e(money((float) $odenecek['toplam_kurye'])) ?></dd>
                </div>
                <div class="crm-kart-kar__result">
                    <dt>İşletmeye verilecek</dt>
                    <dd><?= e(money((float) $odenecek['toplam_isletmeye'])) ?></dd>
                </div>
            </dl>
        </div>

        <?php if (!$odenecek['isletmeler']): ?>
            <p class="muted" style="margin:0.85rem 0 0">Online kredi kartı ile tamamlanmış sipariş yok.</p>
        <?php else: ?>
            <div class="crm-table-wrap" style="margin-top:0.85rem">
                <table class="crm-table">
                    <thead>
                    <tr>
                        <th>İşletme</th>
                        <th>Sipariş</th>
                        <th>Müşteri</th>
                        <th>Kesintiler</th>
                        <th>İşletmeye</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($odenecek['isletmeler'] as $row): ?>
                        <tr>
                            <td>
                                <strong><?= e((string) $row['isletme_adi']) ?></strong>
                                <small class="muted" style="display:block">#<?= (int) $row['id'] ?></small>
                            </td>
                            <td><?= (int) $row['siparis_adet'] ?></td>
                            <td><?= e(money((float) $row['musteri'])) ?></td>
                            <td class="muted" style="font-size:0.82rem;white-space:nowrap">
                                Kom. −<?= e(money((float) $row['komisyon'])) ?>
                                · Öd. −<?= e(money((float) $row['odeme'])) ?>
                                · Kur. −<?= e(money((float) $row['kurye'])) ?>
                            </td>
                            <td><strong><?= e(money((float) $row['isletmeye'])) ?></strong></td>
                            <td>
                                <a class="btn btn-ghost btn-sm" href="<?= e(url('/pages/yonetim/muhasebe.php?sekme=takip&isletme_id=' . (int) $row['id'])) ?>">Detay</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

<?php elseif ($sekme === 'kuryego'): ?>
    <?php $kg = $kuryegoOdeme ?? yonetim_kuryego_kurye_odemeleri(200); ?>
    <div class="panel crm-panel">
        <h2 class="crm-panel__title">KuryeGO · Kurye ödemeleri</h2>
        <p class="muted" style="margin:0.35rem 0 0">
            Teslim edilen KuryeGO siparişlerinde hangi kuryenin ne kadar kazandığı ve kalan ödeme.
            Kaynak: KuryeGO <code>courier_delivery_earnings</code> × paket adedi.
            Ödeme işaretleme KuryeGO yönetim paneli (<code>admin/kurye-odeme.php</code>) üzerinden yapılır.
        </p>

        <?php if (!$kg['ok']): ?>
            <p class="crm-notice crm-notice--warn" style="margin-top:0.85rem"><?= e((string) ($kg['error'] ?? 'Bağlantı yok')) ?></p>
        <?php else: ?>
            <div class="crm-kart-kar crm-kart-kar--yonetim">
                <dl class="crm-kart-kar__grid">
                    <div>
                        <dt>Toplam kazanç</dt>
                        <dd><?= e(money((float) $kg['toplam_kazanc'])) ?></dd>
                    </div>
                    <div>
                        <dt>Ödenen</dt>
                        <dd><?= e(money((float) $kg['toplam_odenen'])) ?></dd>
                    </div>
                    <div class="crm-kart-kar__result">
                        <dt>Kalan ödenecek</dt>
                        <dd><?= e(money((float) $kg['toplam_kalan'])) ?></dd>
                    </div>
                </dl>
            </div>

            <h3 class="crm-panel__subtitle">Kurye özeti</h3>
            <?php if (!$kg['kuryeler']): ?>
                <p class="muted">Teslim edilmiş KuryeGO siparişi yok.</p>
            <?php else: ?>
                <div class="crm-table-wrap">
                    <table class="crm-table">
                        <thead>
                        <tr>
                            <th>Kurye</th>
                            <th>Teslim</th>
                            <th>Kazanç</th>
                            <th>Ödenen</th>
                            <th>Kalan</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($kg['kuryeler'] as $row): ?>
                            <tr>
                                <td>
                                    <strong><?= e((string) $row['courier_name']) ?></strong>
                                    <small class="muted" style="display:block">
                                        #<?= (int) $row['courier_id'] ?>
                                        <?php if ($row['courier_phone'] !== ''): ?>
                                            · <?= e((string) $row['courier_phone']) ?>
                                        <?php endif; ?>
                                    </small>
                                </td>
                                <td><?= (int) $row['adet'] ?></td>
                                <td><?= e(money((float) $row['kazanc'])) ?></td>
                                <td><?= e(money((float) $row['odenen'])) ?></td>
                                <td>
                                    <?php if ((float) $row['kalan'] > 0): ?>
                                        <strong class="crm-amt-due"><?= e(money((float) $row['kalan'])) ?></strong>
                                    <?php else: ?>
                                        <span class="muted">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <h3 class="crm-panel__subtitle">Teslimat hareketleri</h3>
            <?php if (!$kg['satirlar']): ?>
                <p class="muted">Kayıt yok.</p>
            <?php else: ?>
                <div class="crm-table-wrap">
                    <table class="crm-table">
                        <thead>
                        <tr>
                            <th>Delivery</th>
                            <th>Kurye</th>
                            <th>İşletme</th>
                            <th>İşletme ücreti</th>
                            <th>Kurye kazanç</th>
                            <th>Kalan</th>
                            <th>Tarih</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($kg['satirlar'] as $row): ?>
                            <tr>
                                <td>#<?= (int) $row['delivery_id'] ?></td>
                                <td>
                                    <strong><?= e((string) $row['courier_name']) ?></strong>
                                    <small class="muted" style="display:block">#<?= (int) $row['courier_id'] ?></small>
                                </td>
                                <td><?= e((string) $row['company_name']) ?></td>
                                <td class="muted"><?= e(money((float) $row['business_fee'])) ?></td>
                                <td><?= e(money((float) $row['kazanc'])) ?></td>
                                <td>
                                    <?php if ((float) $row['kalan'] > 0): ?>
                                        <strong class="crm-amt-due"><?= e(money((float) $row['kalan'])) ?></strong>
                                    <?php else: ?>
                                        <span class="crm-amt-pay"><?= e(money(0)) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="muted"><?= e(date('d.m.Y H:i', strtotime((string) $row['tarih']))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

<?php elseif ($sekme === 'bekleyen'): ?>
    <div class="panel crm-panel">
        <h2 class="crm-panel__title">Onay bekleyen havaleler</h2>
        <p class="muted" style="margin:0.35rem 0 0">İşletme dekont bildirimi yaptı; onaylayınca borç düşer ve ciroya yazılır.</p>
        <?php if (!$bekleyenOdemeler): ?>
            <p class="muted" style="margin:0.85rem 0 0">Bekleyen ödeme yok.</p>
        <?php else: ?>
            <div class="crm-table-wrap" style="margin-top:0.85rem">
                <table class="crm-table">
                    <thead>
                    <tr>
                        <th>#</th>
                        <th>İşletme</th>
                        <th>Tutar</th>
                        <th>Referans</th>
                        <th>Tarih</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($bekleyenOdemeler as $od): ?>
                        <tr>
                            <td>#<?= (int) $od['id'] ?></td>
                            <td><strong><?= e((string) $od['isletme_adi']) ?></strong></td>
                            <td><strong><?= e(money((float) $od['tutar'])) ?></strong></td>
                            <td>
                                <?= e($odemeYontemLabel((string) $od['yontem'])) ?>
                                <?php if (!empty($od['referans'])): ?>
                                    <br><small><?= e((string) $od['referans']) ?></small>
                                <?php endif; ?>
                                <?php if (!empty($od['notlar'])): ?>
                                    <br><small class="muted"><?= e((string) $od['notlar']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td class="muted"><?= e(date('d.m.Y H:i', strtotime((string) $od['created_at']))) ?></td>
                            <td class="crm-table__actions">
                                <form method="post" style="display:inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="onayla">
                                    <input type="hidden" name="odeme_id" value="<?= (int) $od['id'] ?>">
                                    <input type="hidden" name="redirect_sekme" value="bekleyen">
                                    <button class="btn btn-primary btn-sm" type="submit" data-confirm="Bu havaleyi onayla? Tutar cirosuna eklenir.">Onayla</button>
                                </form>
                                <form method="post" style="display:inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="reddet">
                                    <input type="hidden" name="odeme_id" value="<?= (int) $od['id'] ?>">
                                    <input type="hidden" name="redirect_sekme" value="bekleyen">
                                    <button class="btn btn-ghost btn-sm" type="submit" data-confirm="Bu bildirimi reddet?">Reddet</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

<?php else: ?>
    <div class="panel crm-panel">
        <h2 class="crm-panel__title">Borç ödeme hareketleri</h2>
        <p class="muted" style="margin:0.35rem 0 0">Son 50 kayıt — işletmeden platforma yapılan ödemeler.</p>
        <?php if (!$hareketler): ?>
            <p class="muted" style="margin:0.85rem 0 0">Henüz ödeme hareketi yok.</p>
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
                    <?php foreach ($hareketler as $od): ?>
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
<?php endif; ?>

<?php require __DIR__ . '/../../includes/yonetim_footer.php'; ?>

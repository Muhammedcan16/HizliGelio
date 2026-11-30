<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('isletme');

$isletmeId = current_isletme_id($pdo);
if (!$isletmeId) {
    flash('error', 'İşletme bilgilerini tamamlamalısın.');
    redirect('/pages/auth/isletme_kayit.php?tamamla=1');
}

ensure_siparis_iptal_gerekce_column($pdo);

if (isset($_GET['bildirim']) && (string) $_GET['bildirim'] === '1' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $bildirimStmt = $pdo->prepare(
        "SELECT id FROM siparisler
         WHERE isletme_id = ? AND durum IN ('hazirlaniyor', 'beklemede')
         ORDER BY id ASC"
    );
    $bildirimStmt->execute([$isletmeId]);
    $ids = array_map('intval', $bildirimStmt->fetchAll(PDO::FETCH_COLUMN));
    echo json_encode(['ids' => $ids], JSON_UNESCAPED_UNICODE);
    exit;
}

$allowed = siparis_durumlari();

/**
 * @return array{bas:string,bit:string,etiket:string,onceki:string,sonraki:string}
 */
function siparisler_donem(string $gorunum, string $tarih): array
{
    $ts = strtotime($tarih) ?: time();
    if ($gorunum === 'gunluk') {
        $bas = date('Y-m-d', $ts);
        return [
            'bas' => $bas,
            'bit' => $bas,
            'etiket' => date('d.m.Y', $ts),
            'onceki' => date('Y-m-d', strtotime('-1 day', $ts)),
            'sonraki' => date('Y-m-d', strtotime('+1 day', $ts)),
        ];
    }

    if ($gorunum === 'haftalik') {
        $dow = (int) date('N', $ts);
        $basTs = strtotime('-' . ($dow - 1) . ' days', $ts);
        $bitTs = strtotime('+' . (7 - $dow) . ' days', $ts);
        return [
            'bas' => date('Y-m-d', $basTs),
            'bit' => date('Y-m-d', $bitTs),
            'etiket' => date('d.m.Y', $basTs) . ' – ' . date('d.m.Y', $bitTs),
            'onceki' => date('Y-m-d', strtotime('-7 days', $basTs)),
            'sonraki' => date('Y-m-d', strtotime('+7 days', $basTs)),
        ];
    }

    $bas = date('Y-m-01', $ts);
    $bit = date('Y-m-t', $ts);
    $aylar = [
        1 => 'Ocak', 2 => 'Şubat', 3 => 'Mart', 4 => 'Nisan', 5 => 'Mayıs', 6 => 'Haziran',
        7 => 'Temmuz', 8 => 'Ağustos', 9 => 'Eylül', 10 => 'Ekim', 11 => 'Kasım', 12 => 'Aralık',
    ];
    return [
        'bas' => $bas,
        'bit' => $bit,
        'etiket' => ($aylar[(int) date('n', $ts)] ?? '') . ' ' . date('Y', $ts),
        'onceki' => date('Y-m-d', strtotime($bas . ' -1 month')),
        'sonraki' => date('Y-m-d', strtotime($bas . ' +1 month')),
    ];
}

function siparisler_redirect_qs(string $filtre, string $gorunum, string $tarih): string
{
    $params = [];
    if ($filtre !== '') {
        $params['durum'] = $filtre;
    }
    if (in_array($filtre, ['', 'teslim', 'iptal'], true)) {
        $params['gorunum'] = $gorunum;
        $params['tarih'] = $tarih;
    }
    $qs = http_build_query($params);
    return '/pages/isletme/siparisler.php' . ($qs !== '' ? '?' . $qs : '');
}

$filtre = (string) ($_GET['durum'] ?? '');
if ($filtre === 'beklemede') {
    $filtre = 'hazirlaniyor';
}
if ($filtre !== '' && !in_array($filtre, $allowed, true)) {
    $filtre = '';
}

$gorunum = (string) ($_GET['gorunum'] ?? 'gunluk');
if (!in_array($gorunum, ['gunluk', 'haftalik', 'aylik'], true)) {
    $gorunum = 'gunluk';
}
$tarih = trim((string) ($_GET['tarih'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tarih)) {
    $tarih = date('Y-m-d');
}
$donem = siparisler_donem($gorunum, $tarih);
$donemAktif = in_array($filtre, ['', 'teslim', 'iptal'], true);
$kapaliTarihExpr = 'DATE(COALESCE(s.kurye_teslim_at, s.updated_at, s.created_at))';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $action = (string) ($_POST['action'] ?? '');
    $redirectDurum = (string) ($_POST['redirect_durum'] ?? '');
    $redirectGorunum = (string) ($_POST['redirect_gorunum'] ?? $gorunum);
    $redirectTarih = (string) ($_POST['redirect_tarih'] ?? $tarih);
    if (!in_array($redirectGorunum, ['gunluk', 'haftalik', 'aylik'], true)) {
        $redirectGorunum = 'gunluk';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $redirectTarih)) {
        $redirectTarih = date('Y-m-d');
    }
    if ($redirectDurum === 'beklemede') {
        $redirectDurum = 'hazirlaniyor';
    }
    if ($redirectDurum !== '' && !in_array($redirectDurum, $allowed, true)) {
        $redirectDurum = '';
    }

    $stmt = $pdo->prepare(
        'SELECT id, durum, teslimat_modu, kurye_cagrildi_at FROM siparisler WHERE id = ? AND isletme_id = ? LIMIT 1'
    );
    $stmt->execute([$id, $isletmeId]);
    $siparis = $stmt->fetch();

    if (!$siparis) {
        flash('error', 'Sipariş bulunamadı.');
    } elseif ($action === 'iptal') {
        $gerekce = trim((string) ($_POST['iptal_gerekce'] ?? ''));
        if ($gerekce === '') {
            flash('error', 'İptal için gerekçe yazmalısın.');
        } elseif (mb_strlen($gerekce) > 500) {
            flash('error', 'İptal gerekçesi en fazla 500 karakter olabilir.');
        } else {
            $upd = $pdo->prepare(
                "UPDATE siparisler
                 SET durum = 'iptal', iptal_gerekce = ?
                 WHERE id = ? AND isletme_id = ? AND durum IN ('hazirlaniyor', 'beklemede')"
            );
            $upd->execute([$gerekce, $id, $isletmeId]);
            flash(
                $upd->rowCount() > 0 ? 'success' : 'error',
                $upd->rowCount() > 0
                    ? ('Sipariş #' . $id . ' iptal edildi.')
                    : 'Yalnızca hazırlanan siparişler iptal edilebilir.'
            );
        }
    } elseif ($action === 'kendi_kurye') {
        $durum = (string) $siparis['durum'];
        if (!in_array($durum, ['hazirlaniyor', 'beklemede'], true)) {
            flash('error', 'Yalnızca hazırlanan siparişler kendi kurye ile gönderilebilir.');
        } elseif (!empty($siparis['kurye_cagrildi_at']) || ($siparis['teslimat_modu'] ?? '') === 'platform') {
            flash('error', 'Bu sipariş için platform kuryesi seçilmiş. Kendi kurye kullanılamaz.');
        } else {
            $pdo->prepare(
                "UPDATE siparisler
                 SET teslimat_modu = 'kendi', durum = 'hazirlaniyor'
                 WHERE id = ? AND isletme_id = ?"
            )->execute([$id, $isletmeId]);
            flash('success', 'Sipariş #' . $id . ' kendi kuryenle ilerleyecek. Yola çıkınca işaretle.');
        }
    } elseif ($action === 'yola_cikti') {
        if (($siparis['teslimat_modu'] ?? '') !== 'kendi') {
            flash('error', 'Bu işlem yalnızca kendi kurye teslimatında geçerli.');
        } elseif (!in_array((string) $siparis['durum'], ['hazirlaniyor', 'beklemede'], true)) {
            flash('error', 'Sipariş hazırlanıyor durumunda olmalı.');
        } else {
            $pdo->prepare(
                "UPDATE siparisler
                 SET durum = 'yolda', kurye_alindi_at = NOW()
                 WHERE id = ? AND isletme_id = ?"
            )->execute([$id, $isletmeId]);
            flash('success', 'Sipariş #' . $id . ' yolda — kendi kuryen teslimata çıktı.');
        }
    } elseif ($action === 'teslim') {
        if (($siparis['teslimat_modu'] ?? '') !== 'kendi') {
            flash('error', 'Bu işlem yalnızca kendi kurye teslimatında geçerli. Platform kuryesi için Kurye çağır sayfasını kullan.');
        } elseif ((string) $siparis['durum'] !== 'yolda') {
            flash('error', 'Yalnızca yoldaki siparişler teslim edilebilir.');
        } else {
            $pdo->prepare(
                "UPDATE siparisler
                 SET durum = 'teslim', kurye_teslim_at = NOW()
                 WHERE id = ? AND isletme_id = ?"
            )->execute([$id, $isletmeId]);
            flash('success', 'Sipariş #' . $id . ' teslim edildi.');
        }
    } else {
        flash('error', 'Geçersiz işlem.');
    }

    redirect(siparisler_redirect_qs($redirectDurum, $redirectGorunum, $redirectTarih));
}

$aktifCountStmt = $pdo->prepare(
    "SELECT
        CASE WHEN durum = 'beklemede' THEN 'hazirlaniyor' ELSE durum END AS durum_norm,
        COUNT(*) AS adet
     FROM siparisler
     WHERE isletme_id = ? AND durum IN ('hazirlaniyor', 'beklemede', 'yolda')
     GROUP BY durum_norm"
);
$aktifCountStmt->execute([$isletmeId]);
$counts = array_fill_keys($allowed, 0);
foreach ($aktifCountStmt->fetchAll() as $row) {
    $d = (string) $row['durum_norm'];
    if (isset($counts[$d])) {
        $counts[$d] = (int) $row['adet'];
    }
}

$kapaliCountStmt = $pdo->prepare(
    "SELECT
        durum AS durum_norm,
        COUNT(*) AS adet
     FROM siparisler s
     WHERE s.isletme_id = ?
       AND s.durum IN ('teslim', 'iptal')
       AND {$kapaliTarihExpr} BETWEEN ? AND ?
     GROUP BY durum_norm"
);
$kapaliCountStmt->execute([$isletmeId, $donem['bas'], $donem['bit']]);
foreach ($kapaliCountStmt->fetchAll() as $row) {
    $d = (string) $row['durum_norm'];
    if (isset($counts[$d])) {
        $counts[$d] = (int) $row['adet'];
    }
}

$toplamSayi = $counts['hazirlaniyor'] + $counts['yolda'] + $counts['teslim'] + $counts['iptal'];

$selectSql = "SELECT s.*, k.ad AS musteri_ad, k.telefon AS musteri_telefon
              FROM siparisler s
              JOIN kullanicilar k ON k.id = s.musteri_id";

if ($filtre === 'hazirlaniyor') {
    $stmt = $pdo->prepare(
        "{$selectSql}
         WHERE s.isletme_id = ? AND s.durum IN ('hazirlaniyor', 'beklemede')
         ORDER BY s.created_at ASC, s.id ASC"
    );
    $stmt->execute([$isletmeId]);
} elseif ($filtre === 'yolda') {
    $stmt = $pdo->prepare(
        "{$selectSql}
         WHERE s.isletme_id = ? AND s.durum = 'yolda'
         ORDER BY COALESCE(s.kurye_alindi_at, s.updated_at, s.created_at) ASC, s.id ASC"
    );
    $stmt->execute([$isletmeId]);
} elseif ($filtre === 'teslim' || $filtre === 'iptal') {
    $stmt = $pdo->prepare(
        "{$selectSql}
         WHERE s.isletme_id = ? AND s.durum = ?
           AND {$kapaliTarihExpr} BETWEEN ? AND ?
         ORDER BY COALESCE(s.kurye_teslim_at, s.updated_at, s.created_at) DESC, s.id DESC"
    );
    $stmt->execute([$isletmeId, $filtre, $donem['bas'], $donem['bit']]);
} else {
    $stmt = $pdo->prepare(
        "{$selectSql}
         WHERE s.isletme_id = ?
           AND (
             s.durum IN ('hazirlaniyor', 'beklemede', 'yolda')
             OR (
               s.durum IN ('teslim', 'iptal')
               AND {$kapaliTarihExpr} BETWEEN ? AND ?
             )
           )
         ORDER BY
           CASE
             WHEN s.durum IN ('hazirlaniyor', 'beklemede') THEN 0
             WHEN s.durum = 'yolda' THEN 1
             WHEN s.durum = 'teslim' THEN 2
             ELSE 3
           END ASC,
           CASE
             WHEN s.durum IN ('hazirlaniyor', 'beklemede') THEN s.created_at
             WHEN s.durum = 'yolda' THEN COALESCE(s.kurye_alindi_at, s.updated_at, s.created_at)
             ELSE NULL
           END ASC,
           CASE
             WHEN s.durum IN ('teslim', 'iptal') THEN COALESCE(s.kurye_teslim_at, s.updated_at, s.created_at)
             ELSE NULL
           END DESC,
           s.id ASC"
    );
    $stmt->execute([$isletmeId, $donem['bas'], $donem['bit']]);
}
$siparisler = $stmt->fetchAll();

$kalemStmt = $pdo->prepare(
    'SELECT * FROM siparis_kalemleri WHERE siparis_id = ? ORDER BY id ASC'
);

$pageTitle = 'Siparişler';
$isletmeNav = 'siparisler';

kuryego_ensure_schema($pdo);
$isletmeRow = $pdo->prepare('SELECT il, kuryego_kullanim FROM isletmeler WHERE id = ? LIMIT 1');
$isletmeRow->execute([$isletmeId]);
$isletmeBilgi = $isletmeRow->fetch() ?: [];
$isletmeIl = (string) ($isletmeBilgi['il'] ?? '');
$kuryegoKullanimAcik = (int) ($isletmeBilgi['kuryego_kullanim'] ?? 1) === 1;
$platformKuryeAktif = kuryego_bolgede_mi($isletmeIl) && $kuryegoKullanimAcik;
$platformKuryeMesaj = kuryego_bolgede_mi($isletmeIl)
    ? kuryego_kullanim_kapali_mesaj()
    : kuryego_bolge_yok_mesaj();

$chipQs = static function (string $durum = '') use ($gorunum, $tarih): string {
    $params = [];
    if ($durum !== '') {
        $params['durum'] = $durum;
    }
    if ($durum === '' || $durum === 'teslim' || $durum === 'iptal') {
        $params['gorunum'] = $gorunum;
        $params['tarih'] = $tarih;
    }
    $qs = http_build_query($params);
    return url('/pages/isletme/siparisler.php' . ($qs !== '' ? '?' . $qs : ''));
};

require __DIR__ . '/../../includes/isletme_header.php';
?>

<div class="orders-toolbar">
    <div class="orders-toolbar__row">
        <div class="orders-toolbar__chips" role="tablist" aria-label="Sipariş durumu">
            <a class="crm-filter-chip<?= $filtre === '' ? ' is-active' : '' ?>" href="<?= e($chipQs()) ?>">
                Tümü <span><?= $toplamSayi ?></span>
            </a>
            <?php foreach ($allowed as $d): ?>
                <a class="crm-filter-chip crm-filter-chip--<?= e($d) ?><?= $filtre === $d ? ' is-active' : '' ?>"
                   href="<?= e($chipQs($d)) ?>">
                    <?= e(durum_label($d)) ?> <span><?= (int) $counts[$d] ?></span>
                </a>
            <?php endforeach; ?>
        </div>
        <?php if ($platformKuryeAktif): ?>
            <a class="btn btn-primary btn-sm orders-toolbar__kurye" href="<?= e(url('/pages/isletme/kurye_cagir.php')) ?>">Kurye çağır</a>
        <?php endif; ?>
    </div>

    <?php if ($donemAktif): ?>
        <div class="orders-toolbar__row orders-toolbar__row--period">
            <div class="crm-period-tabs crm-period-tabs--compact" aria-label="Dönem">
                <?php
                $tabs = ['gunluk' => 'Günlük', 'haftalik' => 'Haftalık', 'aylik' => 'Aylık'];
                foreach ($tabs as $key => $label):
                    $href = url(siparisler_redirect_qs($filtre, $key, $tarih));
                    ?>
                    <a class="crm-period-tab<?= $gorunum === $key ? ' is-active' : '' ?>" href="<?= e($href) ?>"><?= e($label) ?></a>
                <?php endforeach; ?>
            </div>
            <div class="crm-period-nav crm-period-nav--orders">
                <a class="btn btn-ghost btn-sm crm-period-nav__btn" href="<?= e(url(siparisler_redirect_qs($filtre, $gorunum, $donem['onceki']))) ?>" aria-label="Önceki dönem">‹</a>
                <strong class="crm-period-nav__label"><?= e($donem['etiket']) ?></strong>
                <a class="btn btn-ghost btn-sm crm-period-nav__btn" href="<?= e(url(siparisler_redirect_qs($filtre, $gorunum, $donem['sonraki']))) ?>" aria-label="Sonraki dönem">›</a>
                <input
                    class="crm-input crm-period-date crm-period-date--compact"
                    type="date"
                    value="<?= e($tarih) ?>"
                    aria-label="Tarih seç"
                    title="Takvimden seç"
                    onchange="location.href='<?= e(url('/pages/isletme/siparisler.php?' . http_build_query(array_filter(['durum' => $filtre !== '' ? $filtre : null, 'gorunum' => $gorunum])) . '&tarih=')) ?>'+this.value"
                >
            </div>
        </div>
        <p class="orders-toolbar__hint">Hazırlanan ve yoldaki siparişler üstte durur. Teslim ve iptal yalnızca bu dönemde listelenir.</p>
    <?php endif; ?>
</div>

<?php if (!$platformKuryeAktif): ?>
    <div class="crm-notice crm-notice--warn" role="status">
        <?= e($platformKuryeMesaj) ?>
    </div>
<?php endif; ?>

<?php if (!$siparisler): ?>
    <div class="crm-empty">
        <strong>Sipariş yok</strong>
        <p class="muted">Bu görünümde henüz sipariş bulunmuyor.</p>
    </div>
<?php else: ?>
    <div class="crm-order-list">
        <?php
        $sonGrup = null;
        foreach ($siparisler as $siparis):
            $kalemStmt->execute([(int) $siparis['id']]);
            $kalemler = $kalemStmt->fetchAll();
            $kalemAdet = 0;
            foreach ($kalemler as $k) {
                $kalemAdet += (int) $k['adet'];
            }
            $durum = (string) $siparis['durum'];
            if ($durum === 'beklemede') {
                $durum = 'hazirlaniyor';
            }
            $modu = (string) ($siparis['teslimat_modu'] ?? '');
            $platformSecildi = $modu === 'platform' || !empty($siparis['kurye_cagrildi_at']);
            $kendiSecildi = $modu === 'kendi';
            $iptalEdilebilir = in_array((string) $siparis['durum'], ['hazirlaniyor', 'beklemede'], true);
            $secimYapilmadi = $durum === 'hazirlaniyor' && !$platformSecildi && !$kendiSecildi;

            if ($filtre === '' && $durum !== $sonGrup):
                $sonGrup = $durum;
                $grupBaslik = match ($durum) {
                    'hazirlaniyor' => 'Hazırlanıyor',
                    'yolda' => 'Yolda',
                    'teslim' => 'Teslim · ' . $donem['etiket'],
                    'iptal' => 'İptal · ' . $donem['etiket'],
                    default => durum_label($durum),
                };
                ?>
                <h2 class="crm-order-group"><?= e($grupBaslik) ?></h2>
            <?php endif; ?>

            <article class="crm-order<?= $durum === 'hazirlaniyor' ? ' crm-order--urgent' : ($durum === 'yolda' ? ' crm-order--yolda' : '') ?>">
                <div class="crm-order__head">
                    <div class="crm-order__id">
                        <span class="crm-order__hash">#<?= (int) $siparis['id'] ?></span>
                        <div>
                            <strong><?= e($siparis['musteri_ad']) ?></strong>
                            <small>
                                <?= e(date('d.m.Y H:i', strtotime($siparis['created_at']))) ?>
                                · <?= $kalemAdet ?> ürün
                                <?php if (!empty($siparis['musteri_telefon'])): ?>
                                    · <?= e($siparis['musteri_telefon']) ?>
                                <?php endif; ?>
                            </small>
                        </div>
                    </div>
                    <div class="crm-order__meta">
                        <span class="crm-order__total"><?= e(money($siparis['toplam'])) ?></span>
                        <span class="badge badge-<?= e($durum) ?>"><?= e(durum_label($durum)) ?></span>
                        <?php if ($kendiSecildi): ?>
                            <span class="badge badge-aktif">Kendi kurye</span>
                        <?php elseif ($platformSecildi): ?>
                            <span class="badge badge-yolda">Platform kurye</span>
                        <?php endif; ?>
                    </div>
                </div>

                <ul class="crm-order__items">
                    <?php foreach ($kalemler as $kalem): ?>
                        <li>
                            <span class="crm-order__qty"><?= (int) $kalem['adet'] ?>×</span>
                            <div>
                                <strong><?= e($kalem['urun_adi']) ?></strong>
                                <?php if (!empty($kalem['secenekler'])): ?>
                                    <small><?= e($kalem['secenekler']) ?></small>
                                <?php endif; ?>
                            </div>
                            <em><?= e(money((float) $kalem['birim_fiyat'] * (int) $kalem['adet'])) ?></em>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <div class="crm-order__info">
                    <div>
                        <span>Adres</span>
                        <p><?= e($siparis['teslimat_adresi']) ?></p>
                    </div>
                    <?php if (!empty($siparis['notlar'])): ?>
                        <div>
                            <span>Not</span>
                            <p><?= e($siparis['notlar']) ?></p>
                        </div>
                    <?php endif; ?>
                    <?php if ($durum === 'iptal' && !empty($siparis['iptal_gerekce'])): ?>
                        <div>
                            <span>İptal gerekçesi</span>
                            <p><?= e((string) $siparis['iptal_gerekce']) ?></p>
                        </div>
                    <?php endif; ?>
                    <div>
                        <span>Ödeme</span>
                        <p><?= e(odeme_yontemi_label((string) $siparis['odeme_yontemi'])) ?></p>
                    </div>
                    <?php if ($kendiSecildi || $platformSecildi): ?>
                        <div>
                            <span>Teslimat</span>
                            <p>
                                <?= $kendiSecildi ? 'Kendi kurye' : 'Platform kurye' ?>
                                <?php if (!empty($siparis['kurye_cagrildi_at'])): ?>
                                    · Çağrıldı <?= e(date('H:i', strtotime((string) $siparis['kurye_cagrildi_at']))) ?>
                                <?php endif; ?>
                                <?php if (!empty($siparis['kurye_alindi_at'])): ?>
                                    · Yola çıktı <?= e(date('H:i', strtotime((string) $siparis['kurye_alindi_at']))) ?>
                                <?php endif; ?>
                                <?php if (!empty($siparis['kurye_teslim_at'])): ?>
                                    · Teslim <?= e(date('H:i', strtotime((string) $siparis['kurye_teslim_at']))) ?>
                                <?php endif; ?>
                            </p>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="crm-order__actions">
                    <?php if ($secimYapilmadi): ?>
                        <div class="crm-ship-choice" role="group" aria-label="Teslimat seçeneği">
                            <?php if ($platformKuryeAktif): ?>
                                <a class="btn btn-primary btn-sm" href="<?= e(url('/pages/isletme/kurye_cagir.php')) ?>">Platform kurye çağır</a>
                            <?php else: ?>
                                <button
                                    type="button"
                                    class="btn btn-primary btn-sm is-disabled"
                                    aria-disabled="true"
                                    title="<?= e($platformKuryeMesaj) ?>"
                                    data-kuryego-unavailable
                                    data-kuryego-message="<?= e($platformKuryeMesaj) ?>"
                                >Platform kurye çağır</button>
                            <?php endif; ?>
                            <form method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int) $siparis['id'] ?>">
                                <input type="hidden" name="action" value="kendi_kurye">
                                <input type="hidden" name="redirect_durum" value="<?= e($filtre) ?>">
                                <input type="hidden" name="redirect_gorunum" value="<?= e($gorunum) ?>">
                                <input type="hidden" name="redirect_tarih" value="<?= e($tarih) ?>">
                                <button class="btn btn-outline btn-sm" type="submit">Kendi kuryemle gönder</button>
                            </form>
                        </div>
                    <?php elseif ($kendiSecildi && $durum === 'hazirlaniyor'): ?>
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int) $siparis['id'] ?>">
                            <input type="hidden" name="action" value="yola_cikti">
                            <input type="hidden" name="redirect_durum" value="<?= e($filtre) ?>">
                            <input type="hidden" name="redirect_gorunum" value="<?= e($gorunum) ?>">
                            <input type="hidden" name="redirect_tarih" value="<?= e($tarih) ?>">
                            <button class="btn btn-primary btn-sm" type="submit">Yola çıktı</button>
                        </form>
                    <?php elseif ($kendiSecildi && $durum === 'yolda'): ?>
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int) $siparis['id'] ?>">
                            <input type="hidden" name="action" value="teslim">
                            <input type="hidden" name="redirect_durum" value="<?= e($filtre) ?>">
                            <input type="hidden" name="redirect_gorunum" value="<?= e($gorunum) ?>">
                            <input type="hidden" name="redirect_tarih" value="<?= e($tarih) ?>">
                            <button class="btn btn-primary btn-sm" type="submit">Teslim edildi</button>
                        </form>
                    <?php elseif ($platformSecildi && ($durum === 'hazirlaniyor' || $durum === 'yolda')): ?>
                        <?php if ($platformKuryeAktif): ?>
                            <a class="btn btn-primary btn-sm" href="<?= e(url('/pages/isletme/kurye_cagir.php')) ?>">Kurye sayfası</a>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php if ($iptalEdilebilir): ?>
                        <button
                            type="button"
                            class="btn btn-ghost btn-sm"
                            data-iptal-open
                            data-siparis-id="<?= (int) $siparis['id'] ?>"
                            data-siparis-no="#<?= (int) $siparis['id'] ?>"
                        >İptal et</button>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="crm-modal" id="modalSiparisIptal" hidden>
    <div class="crm-modal__backdrop" data-iptal-close></div>
    <div class="crm-modal__dialog crm-modal__dialog--sm" role="dialog" aria-modal="true" aria-labelledby="siparisIptalTitle">
        <div class="crm-modal__head">
            <h2 id="siparisIptalTitle">Sipariş İptal İşlemi Başlatmak Üzeresiniz</h2>
            <button type="button" class="crm-modal__x" data-iptal-close aria-label="Kapat">×</button>
        </div>
        <form method="post" class="crm-form crm-modal__body" id="siparisIptalForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="iptal">
            <input type="hidden" name="id" id="iptalSiparisId" value="">
            <input type="hidden" name="redirect_durum" value="<?= e($filtre) ?>">
            <input type="hidden" name="redirect_gorunum" value="<?= e($gorunum) ?>">
            <input type="hidden" name="redirect_tarih" value="<?= e($tarih) ?>">
            <p class="muted" id="iptalSiparisNo" style="margin:0 0 0.85rem"></p>
            <div class="form-group">
                <label for="iptal_gerekce">Gerekçenizi aşağıya yazınız</label>
                <textarea
                    class="crm-input"
                    id="iptal_gerekce"
                    name="iptal_gerekce"
                    rows="4"
                    required
                    maxlength="500"
                    placeholder="Örn: Ürün stokta kalmadı, mutfak yoğunluğu..."
                ></textarea>
            </div>
            <div class="crm-modal__foot">
                <button type="button" class="btn btn-ghost" data-iptal-close>Vazgeç</button>
                <button class="btn btn-danger" type="submit">Siparişi iptal et</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
  var modal = document.getElementById('modalSiparisIptal');
  var form = document.getElementById('siparisIptalForm');
  var idInput = document.getElementById('iptalSiparisId');
  var noEl = document.getElementById('iptalSiparisNo');
  var gerekce = document.getElementById('iptal_gerekce');

  function openIptal(id, no) {
    if (!modal || !idInput) return;
    idInput.value = String(id || '');
    if (noEl) noEl.textContent = no ? ('Sipariş ' + no) : '';
    if (gerekce) gerekce.value = '';
    modal.hidden = false;
    document.body.classList.add('crm-modal-open');
    setTimeout(function () { if (gerekce) gerekce.focus(); }, 40);
  }

  function closeIptal() {
    if (!modal) return;
    modal.hidden = true;
    document.body.classList.remove('crm-modal-open');
  }

  document.querySelectorAll('[data-iptal-open]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      openIptal(btn.getAttribute('data-siparis-id'), btn.getAttribute('data-siparis-no'));
    });
  });
  document.querySelectorAll('[data-iptal-close]').forEach(function (el) {
    el.addEventListener('click', closeIptal);
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && modal && !modal.hidden) closeIptal();
  });
  if (form) {
    form.addEventListener('submit', function (e) {
      var text = (gerekce && gerekce.value ? gerekce.value : '').trim();
      if (!text) {
        e.preventDefault();
        if (gerekce) gerekce.focus();
        window.alert('Gerekçenizi aşağıya yazınız.');
      }
    });
  }
})();

(function () {
  var url = <?= json_encode(url('/pages/isletme/siparisler.php?bildirim=1'), JSON_UNESCAPED_SLASHES) ?>;
  var known = null;
  var ctx = null;
  var sesKey = 'hg_yeni_siparis_ses';

  function audioCtx() {
    var AC = window.AudioContext || window.webkitAudioContext;
    if (!AC) return null;
    if (!ctx) ctx = new AC();
    if (ctx.state === 'suspended') ctx.resume();
    return ctx;
  }

  function chime() {
    var audio = audioCtx();
    if (!audio || audio.state !== 'running') return false;
    var now = audio.currentTime;
    [784, 1046].forEach(function (freq, i) {
      var osc = audio.createOscillator();
      var gain = audio.createGain();
      osc.type = 'sine';
      osc.frequency.value = freq;
      var start = now + i * 0.16;
      gain.gain.setValueAtTime(0.0001, start);
      gain.gain.exponentialRampToValueAtTime(0.2, start + 0.02);
      gain.gain.exponentialRampToValueAtTime(0.0001, start + 0.38);
      osc.connect(gain);
      gain.connect(audio.destination);
      osc.start(start);
      osc.stop(start + 0.4);
    });
    return true;
  }

  function refreshSoon() {
    setTimeout(function () { location.reload(); }, 650);
  }

  function onNewOrder() {
    if (!chime()) sessionStorage.setItem(sesKey, '1');
    refreshSoon();
  }

  function unlock() {
    audioCtx();
    if (sessionStorage.getItem(sesKey) === '1' && chime()) {
      sessionStorage.removeItem(sesKey);
    }
  }

  document.addEventListener('pointerdown', unlock);
  document.addEventListener('keydown', unlock);

  function poll() {
    fetch(url, { credentials: 'same-origin', cache: 'no-store' })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        var ids = data.ids || [];
        if (known === null) {
          known = {};
          ids.forEach(function (id) { known[id] = 1; });
          return;
        }
        var fresh = ids.some(function (id) { return !known[id]; });
        ids.forEach(function (id) { known[id] = 1; });
        if (fresh) onNewOrder();
      })
      .catch(function () {});
  }

  poll();
  setInterval(poll, 8000);
})();
</script>

<?php require __DIR__ . '/../../includes/isletme_footer.php'; ?>

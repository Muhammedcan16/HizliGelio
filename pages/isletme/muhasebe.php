<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('isletme');

$isletmeId = current_isletme_id($pdo);
if (!$isletmeId) {
    flash('error', 'İşletme bilgilerini tamamlamalısın.');
    redirect('/pages/auth/isletme_kayit.php?tamamla=1');
}

$isletmeOranStmt = $pdo->prepare(
    'SELECT komisyon_orani, odeme_kesinti_orani, kurye_ucreti FROM isletmeler WHERE id = ? LIMIT 1'
);
$isletmeOranStmt->execute([$isletmeId]);
$isletmeOran = $isletmeOranStmt->fetch() ?: [];

$komisyonOran = (float) ($isletmeOran['komisyon_orani'] ?? app_config('muhasebe.komisyon_orani', 0.10));
$odemeOran = (float) ($isletmeOran['odeme_kesinti_orani'] ?? app_config('muhasebe.odeme_kesinti_orani', 0.025));
$kuryeUcret = (float) ($isletmeOran['kurye_ucreti'] ?? app_config('muhasebe.kurye_ucreti', 29.90));

$aylar = [
    1 => 'Ocak', 2 => 'Şubat', 3 => 'Mart', 4 => 'Nisan', 5 => 'Mayıs', 6 => 'Haziran',
    7 => 'Temmuz', 8 => 'Ağustos', 9 => 'Eylül', 10 => 'Ekim', 11 => 'Kasım', 12 => 'Aralık',
];

/**
 * @return array{bas:string,bit:string,etiket:string,onceki:string,sonraki:string}
 */
function muhasebe_donem(string $gorunum, string $tarih): array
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
    $ayIsimleri = [
        1 => 'Ocak', 2 => 'Şubat', 3 => 'Mart', 4 => 'Nisan', 5 => 'Mayıs', 6 => 'Haziran',
        7 => 'Temmuz', 8 => 'Ağustos', 9 => 'Eylül', 10 => 'Ekim', 11 => 'Kasım', 12 => 'Aralık',
    ];
    $etiket = ($ayIsimleri[(int) date('n', $ts)] ?? '') . ' ' . date('Y', $ts);
    return [
        'bas' => $bas,
        'bit' => $bit,
        'etiket' => $etiket,
        'onceki' => date('Y-m-d', strtotime($bas . ' -1 month')),
        'sonraki' => date('Y-m-d', strtotime($bas . ' +1 month')),
    ];
}

function muhasebe_redirect_qs(string $gorunum, string $tarih, string $akis = 'tumu'): string
{
    return '/pages/isletme/muhasebe.php?gorunum=' . urlencode($gorunum)
        . '&tarih=' . urlencode($tarih)
        . '&akis=' . urlencode($akis);
}

$borc = isletme_platform_borc($pdo, $isletmeId, $komisyonOran, $odemeOran, $kuryeUcret);
$kalanBorc = (float) $borc['kalan'];

$gorunum = (string) ($_GET['gorunum'] ?? 'aylik');
if (!in_array($gorunum, ['gunluk', 'haftalik', 'aylik'], true)) {
    $gorunum = 'aylik';
}
$tarih = trim((string) ($_GET['tarih'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tarih)) {
    $tarih = date('Y-m-d');
}

$akis = (string) ($_GET['akis'] ?? 'tumu');
if (!in_array($akis, ['tumu', 'gelir', 'gider'], true)) {
    $akis = 'tumu';
}

$donem = muhasebe_donem($gorunum, $tarih);
$listeBas = $donem['bas'];
$listeBit = $donem['bit'];

$ayBas = date('Y-m-01', strtotime($tarih));
$ayBit = date('Y-m-t', strtotime($tarih));
$ayEtiket = ($aylar[(int) date('n', strtotime($ayBas))] ?? '') . ' ' . date('Y', strtotime($ayBas));

$siparisSql = "SELECT id, toplam, created_at, updated_at, teslimat_modu, kurye_cagrildi_at, odeme_yontemi,
                      COALESCE(updated_at, created_at) AS teslim_tarihi
               FROM siparisler
               WHERE isletme_id = ? AND durum = 'teslim'
                 AND DATE(COALESCE(updated_at, created_at)) BETWEEN ? AND ?
               ORDER BY COALESCE(updated_at, created_at) DESC, id DESC";

$aySiparisStmt = $pdo->prepare($siparisSql);
$aySiparisStmt->execute([$isletmeId, $ayBas, $ayBit]);
$aySiparisler = $aySiparisStmt->fetchAll();
$ayOzet = muhasebe_siparis_ozet($aySiparisler, $komisyonOran, $odemeOran, $kuryeUcret);

$aySiparisGelir = (float) $ayOzet['gelir'];
$ayKurye = (float) $ayOzet['kurye'];
$ayOdeme = (float) $ayOzet['odeme'];
$ayKomisyon = (float) $ayOzet['komisyon'];
$ayToplamGider = (float) $ayOzet['toplam_gider'];
$ayToplamGelir = $aySiparisGelir;
$ayNet = $ayToplamGelir - $ayToplamGider;

$listeSiparisStmt = $pdo->prepare($siparisSql);
$listeSiparisStmt->execute([$isletmeId, $listeBas, $listeBit]);
$listeSiparisler = $listeSiparisStmt->fetchAll();
$listeOzet = muhasebe_siparis_ozet($listeSiparisler, $komisyonOran, $odemeOran, $kuryeUcret);
$ayPaylasim = muhasebe_siparis_paylasim_ozet($aySiparisler, $komisyonOran, $odemeOran, $kuryeUcret);

$siparisSatirlari = [];
foreach ($listeSiparisler as $s) {
    $pay = muhasebe_siparis_paylasim($s, $komisyonOran, $odemeOran, $kuryeUcret);
    $teslim = (string) ($s['teslim_tarihi'] ?? $s['created_at']);
    $siparisSatirlari[] = [
        'id' => (int) $s['id'],
        'tarih' => $teslim,
        'odeme_etiket' => odeme_yontemi_label((string) ($s['odeme_yontemi'] ?? '')),
        'kurye_etiket' => $pay['platform_kurye'] ? 'KuryeGO' : 'Kendi teslimat',
        'pay' => $pay,
    ];
}

$listeGelir = (float) $listeOzet['gelir'];
$listeGider = (float) $listeOzet['toplam_gider'];
$listeNet = $listeGelir - $listeGider;

$pageTitle = 'Muhasebe';
$isletmeNav = 'muhasebe';
require __DIR__ . '/../../includes/isletme_header.php';
?>

<p class="crm-lead">
    Tamamlanan siparişler gelire yazılır; kesintiler gider olarak listelenir.
    <strong>Kredi kartı</strong> ödemelerinde tutar platform üzerinden tahsil edilir; komisyon, ödeme altyapısı ve (varsa) KuryeGO düşülür, kalan <strong>kar</strong>ınızdır.
    Nakit / kapıda POS’ta tahsilat sizdedir; platform kesintilerini <a href="<?= e(url('/pages/isletme/platform_odeme.php')) ?>">Platform ödeme</a> ile kapatırsınız.
    Üst özet her zaman <strong>aylık</strong>tır.
</p>

<div class="crm-money-stats">
    <div class="crm-money-stat crm-money-stat--in">
        <small>Toplam gelir · Aylık</small>
        <strong><?= e(money($ayToplamGelir)) ?></strong>
        <span><?= e($ayEtiket) ?> · Sipariş geliri</span>
    </div>
    <div class="crm-money-stat crm-money-stat--out">
        <small>Toplam gider · Aylık</small>
        <strong><?= e(money($ayToplamGider)) ?></strong>
        <span>
            Kurye <?= e(money($ayKurye)) ?>
            · Ödeme <?= e(money($ayOdeme)) ?>
            · Komisyon <?= e(money($ayKomisyon)) ?>
        </span>
    </div>
    <div class="crm-money-stat crm-money-stat--net<?= $ayNet < 0 ? ' is-neg' : '' ?>">
        <small>Net · Aylık</small>
        <strong><?= e(money($ayNet)) ?></strong>
        <span><?= count($aySiparisler) ?> tamamlanan sipariş</span>
    </div>
    <?php if ($ayPaylasim['kart_adet'] > 0): ?>
        <div class="crm-money-stat crm-money-stat--in">
            <small>Kart karı · Aylık</small>
            <strong><?= e(money((float) $ayPaylasim['kart_isletmeye'])) ?></strong>
            <span>
                <?= (int) $ayPaylasim['kart_adet'] ?> online sipariş ·
                kesinti <?= e(money((float) $ayPaylasim['kart_platform'])) ?>
            </span>
        </div>
    <?php endif; ?>
</div>

<a class="crm-debt-link panel crm-panel" href="<?= e(url('/pages/isletme/platform_odeme.php')) ?>">
    <div>
        <strong>Platform borcu</strong>
        <small>Komisyon ve KuryeGO (nakit / kapıda POS) ödemelerini yap</small>
    </div>
    <div class="crm-debt-link__right">
        <em><?= e(money($kalanBorc)) ?></em>
        <span>Ödeme yap →</span>
    </div>
</a>

<div class="crm-period-bar">
    <div class="crm-period-tabs">
        <?php
        $tabs = ['gunluk' => 'Günlük', 'haftalik' => 'Haftalık', 'aylik' => 'Aylık'];
        foreach ($tabs as $key => $label):
            $href = url(muhasebe_redirect_qs($key, $tarih, $akis));
            ?>
            <a class="crm-period-tab<?= $gorunum === $key ? ' is-active' : '' ?>" href="<?= e($href) ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
    </div>
    <div class="crm-period-nav">
        <a class="btn btn-ghost btn-sm" href="<?= e(url(muhasebe_redirect_qs($gorunum, $donem['onceki'], $akis))) ?>">‹</a>
        <strong><?= e($donem['etiket']) ?></strong>
        <a class="btn btn-ghost btn-sm" href="<?= e(url(muhasebe_redirect_qs($gorunum, $donem['sonraki'], $akis))) ?>">›</a>
    </div>
</div>

<div class="crm-fee-note">
    Oranlar (yönetim panelinden işletmeye özel):
    Platform kurye <?= e(money($kuryeUcret)) ?>/sipariş (yalnızca KuryeGO) ·
    Ödeme %<?= e(rtrim(rtrim(number_format($odemeOran * 100, 2, ',', ''), '0'), ',')) ?> (yalnızca online kart) ·
    Komisyon %<?= e(rtrim(rtrim(number_format($komisyonOran * 100, 2, ',', ''), '0'), ',')) ?>
</div>

<div class="panel crm-panel">
    <div class="muh-panel-head">
        <h2 class="crm-panel__title">Siparişler · <?= e($donem['etiket']) ?></h2>
        <div class="crm-period-tabs" role="tablist" aria-label="Gelir ve gider görünümü">
            <?php
            $akislar = ['tumu' => 'Tümü', 'gelir' => 'Gelir', 'gider' => 'Gider'];
            foreach ($akislar as $akisKey => $akisLabel):
                $akisHref = url(muhasebe_redirect_qs($gorunum, $tarih, $akisKey));
                ?>
                <a class="crm-period-tab<?= $akis === $akisKey ? ' is-active' : '' ?>" href="<?= e($akisHref) ?>"><?= e($akisLabel) ?></a>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if (!$siparisSatirlari): ?>
        <p class="muted" style="margin:0">Bu dönemde tamamlanan sipariş yok.</p>
    <?php else: ?>
        <div class="muh-period-sum">
            <?php if ($akis !== 'gider'): ?>
                <div class="muh-period-sum__item is-in">
                    <small>Gelir</small>
                    <strong>+<?= e(money($listeGelir)) ?></strong>
                </div>
            <?php endif; ?>
            <?php if ($akis !== 'gelir'): ?>
                <div class="muh-period-sum__item is-out">
                    <small>Gider</small>
                    <strong>−<?= e(money($listeGider)) ?></strong>
                </div>
            <?php endif; ?>
            <?php if ($akis === 'tumu'): ?>
                <div class="muh-period-sum__item is-net<?= $listeNet < 0 ? ' is-neg' : '' ?>">
                    <small>Net</small>
                    <strong><?= e(money($listeNet)) ?></strong>
                </div>
            <?php endif; ?>
            <span class="muh-period-sum__count"><?= count($siparisSatirlari) ?> sipariş</span>
        </div>

        <div class="muh-orders">
            <?php foreach ($siparisSatirlari as $satir): ?>
                <?php $pay = $satir['pay']; ?>
                <article class="muh-order">
                    <header class="muh-order__head">
                        <strong>Sipariş #<?= (int) $satir['id'] ?></strong>
                        <span><?= e(date('d.m.Y H:i', strtotime((string) $satir['tarih']))) ?></span>
                        <em><?= e($satir['odeme_etiket']) ?></em>
                        <em class="<?= $pay['platform_kurye'] ? 'is-kurye' : '' ?>"><?= e($satir['kurye_etiket']) ?></em>
                    </header>
                    <dl class="muh-order__grid muh-order__grid--<?= e($akis) ?>">
                        <?php if ($akis !== 'gider'): ?>
                            <div class="is-in">
                                <dt>Sipariş kazancı</dt>
                                <dd>+<?= e(money((float) $pay['toplam'])) ?></dd>
                            </div>
                        <?php endif; ?>
                        <?php if ($akis !== 'gelir'): ?>
                            <div class="is-out">
                                <dt>Komisyon</dt>
                                <dd>−<?= e(money((float) $pay['komisyon'])) ?></dd>
                            </div>
                            <div class="is-out<?= (float) $pay['odeme'] <= 0 ? ' is-none' : '' ?>">
                                <dt>Ödeme altyapısı</dt>
                                <dd>
                                    <?php if ((float) $pay['odeme'] > 0): ?>
                                        −<?= e(money((float) $pay['odeme'])) ?>
                                    <?php else: ?>
                                        Kullanılmadı
                                    <?php endif; ?>
                                </dd>
                            </div>
                            <div class="is-out<?= (float) $pay['kurye'] <= 0 ? ' is-none' : '' ?>">
                                <dt>KuryeGO</dt>
                                <dd>
                                    <?php if ((float) $pay['kurye'] > 0): ?>
                                        −<?= e(money((float) $pay['kurye'])) ?>
                                    <?php else: ?>
                                        Kullanılmadı
                                    <?php endif; ?>
                                </dd>
                            </div>
                            <?php if ($akis === 'gider'): ?>
                                <div class="is-out is-sum">
                                    <dt>Kesinti toplamı</dt>
                                    <dd>−<?= e(money((float) $pay['platform'])) ?></dd>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php if ($akis === 'tumu'): ?>
                            <div class="is-net">
                                <dt>Net</dt>
                                <dd><?= e(money((float) $pay['isletmeye'])) ?></dd>
                            </div>
                        <?php endif; ?>
                    </dl>
                    <?php if ($akis === 'tumu' && !$pay['online']): ?>
                        <p class="muh-order__note">Tahsilat sizde. Komisyon<?= $pay['platform_kurye'] ? ' ve KuryeGO' : '' ?> platform borcuna yazılır.</p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../../includes/isletme_footer.php'; ?>

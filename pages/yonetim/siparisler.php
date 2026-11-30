<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('yonetici');

kuryego_ensure_schema($pdo);
ensure_musteri_hesap_durum($pdo);

$filtreNo = ltrim(trim((string) ($_GET['no'] ?? '')), '#');
$filtreMusteri = trim((string) ($_GET['musteri'] ?? ''));
$filtreIsletme = trim((string) ($_GET['isletme_adi'] ?? ''));
$filtreIl = trim((string) ($_GET['il'] ?? ''));
$filtreIlce = trim((string) ($_GET['ilce'] ?? ''));
$filtreTarih = trim((string) ($_GET['tarih'] ?? ''));
$filtreIsletmeId = isset($_GET['isletme']) ? (int) $_GET['isletme'] : 0;

if ($filtreTarih !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $filtreTarih)) {
    $filtreTarih = '';
}

$iller = location_iller();
if ($filtreIl !== '' && !in_array($filtreIl, $iller, true)) {
    $filtreIl = '';
    $filtreIlce = '';
}
$ilceler = $filtreIl !== '' ? location_ilceler($filtreIl) : [];
if ($filtreIlce !== '' && !in_array($filtreIlce, $ilceler, true)) {
    $filtreIlce = '';
}

$like = static function (string $value): string {
    $value = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    return '%' . $value . '%';
};

$sql = "SELECT s.*,
               i.isletme_adi, i.isletme_turu, i.yetkili_ad, i.vergi_no, i.vergi_dairesi,
               i.durum AS isletme_durum, i.il AS isletme_il, i.ilce AS isletme_ilce,
               i.mahalle AS isletme_mahalle, i.adres AS isletme_adres, i.harita_link,
               i.komisyon_orani, i.odeme_kesinti_orani, i.kurye_ucreti,
               i.kuryego_entity_id, i.kuryego_email, i.kuryego_status AS isletme_kuryego_status,
               i.kuryego_kullanim,
               ik.email AS isletme_email, ik.telefon AS isletme_telefon,
               k.ad AS musteri_ad, k.email AS musteri_email, k.telefon AS musteri_telefon,
               k.il AS musteri_il, k.ilce AS musteri_ilce, k.mahalle AS musteri_mahalle,
               k.adres AS musteri_adres, k.hesap_durum AS musteri_hesap,
               y.yildiz, y.yorum, y.cevap, y.cevap_at, y.created_at AS yorum_at
        FROM siparisler s
        JOIN isletmeler i ON i.id = s.isletme_id
        JOIN kullanicilar ik ON ik.id = i.kullanici_id
        JOIN kullanicilar k ON k.id = s.musteri_id
        LEFT JOIN yorumlar y ON y.siparis_id = s.id
        WHERE 1=1";
$params = [];

if ($filtreNo !== '' && ctype_digit($filtreNo)) {
    $sql .= ' AND CAST(s.id AS CHAR) LIKE ?';
    $params[] = $filtreNo . '%';
}
if ($filtreMusteri !== '') {
    $sql .= ' AND k.ad LIKE ?';
    $params[] = $like($filtreMusteri);
}
if ($filtreIsletme !== '') {
    $sql .= ' AND i.isletme_adi LIKE ?';
    $params[] = $like($filtreIsletme);
}
if ($filtreIsletmeId > 0) {
    $sql .= ' AND s.isletme_id = ?';
    $params[] = $filtreIsletmeId;
}
if ($filtreIl !== '') {
    $sql .= ' AND (i.il = ? OR k.il = ? OR s.teslimat_adresi LIKE ? OR s.teslimat_adresi = ?)';
    $params[] = $filtreIl;
    $params[] = $filtreIl;
    $params[] = '%, ' . $filtreIl;
    $params[] = $filtreIl;
}
if ($filtreIlce !== '') {
    $sql .= ' AND (i.ilce = ? OR k.ilce = ? OR s.teslimat_adresi LIKE ? OR s.teslimat_adresi LIKE ?)';
    $params[] = $filtreIlce;
    $params[] = $filtreIlce;
    $params[] = '%, ' . $filtreIlce . ', %';
    $params[] = $filtreIlce . ', %';
}
if ($filtreTarih !== '') {
    $sql .= ' AND DATE(s.created_at) = ?';
    $params[] = $filtreTarih;
}

$sql .= ' ORDER BY s.id DESC LIMIT 300';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$kalemler = [];
if ($rows !== []) {
    $ids = array_map(static fn (array $row): int => (int) $row['id'], $rows);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $kalemStmt = $pdo->prepare(
        "SELECT * FROM siparis_kalemleri WHERE siparis_id IN ($placeholders) ORDER BY id ASC"
    );
    $kalemStmt->execute($ids);
    foreach ($kalemStmt->fetchAll() as $kalem) {
        $kalemler[(int) $kalem['siparis_id']][] = $kalem;
    }
}

$filtreAktif = $filtreNo !== ''
    || $filtreMusteri !== ''
    || $filtreIsletme !== ''
    || $filtreIsletmeId > 0
    || $filtreIl !== ''
    || $filtreIlce !== ''
    || $filtreTarih !== '';

$yaz = static function (mixed $value): string {
    $text = trim((string) $value);
    return $text === '' ? '—' : $text;
};

$tarihYaz = static function (mixed $value): string {
    $text = trim((string) $value);
    if ($text === '') {
        return '—';
    }
    $ts = strtotime($text);
    return $ts ? date('d.m.Y H:i', $ts) : $text;
};

$yuzdeYaz = static function (mixed $oran): string {
    $n = round((float) $oran * 100, 2);
    $text = rtrim(rtrim(number_format($n, 2, ',', ''), '0'), ',');
    return '%' . ($text === '' ? '0' : $text);
};

ensure_siparis_iletisim_table($pdo);
$iletisimTalepleri = $pdo->query(
    "SELECT t.konu, t.notlar, t.kanal, t.created_at, s.id AS siparis_id, i.isletme_adi, k.ad AS musteri_ad
     FROM siparis_iletisim t
     JOIN siparisler s ON s.id = t.siparis_id
     JOIN isletmeler i ON i.id = s.isletme_id
     JOIN kullanicilar k ON k.id = t.musteri_id
     ORDER BY t.id DESC
     LIMIT 6"
)->fetchAll();
$iletisimKonulari = siparis_iletisim_konulari();

$pageTitle = 'Siparişler';
$yonetimNav = 'siparisler';
require __DIR__ . '/../../includes/yonetim_header.php';
?>

<?php if ($iletisimTalepleri): ?>
    <div class="panel crm-panel" style="margin-bottom:1rem">
        <h2 class="crm-panel__title">Müşteri iletişim talepleri</h2>
        <div class="crm-table-wrap" style="margin-top:0.75rem">
            <table class="crm-table">
                <thead>
                <tr>
                    <th>Sipariş</th>
                    <th>Müşteri</th>
                    <th>Konu</th>
                    <th>Yol</th>
                    <th>Tarih</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($iletisimTalepleri as $talep): ?>
                    <?php $kod = (string) $talep['konu']; ?>
                    <tr>
                        <td>#<?= (int) $talep['siparis_id'] ?> · <?= e((string) $talep['isletme_adi']) ?></td>
                        <td><?= e((string) $talep['musteri_ad']) ?></td>
                        <td>
                            <?= e((string) ($iletisimKonulari[$kod]['label'] ?? $kod)) ?>
                            <?php if (!empty($talep['notlar'])): ?>
                                <small class="muted"> · <?= e((string) $talep['notlar']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td><?= (string) $talep['kanal'] === 'restoran' ? 'Restoran' : 'Çevrimdışı' ?></td>
                        <td class="muted"><?= e(date('d.m.Y H:i', strtotime((string) $talep['created_at']))) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<p class="crm-lead">
    Sipariş no, müşteri, işletme, il, ilçe ve tarihe göre ara. Detayda müşteriye veya işletmeye bakarken gereken bütün alanlar yazar.
</p>

<form method="get" class="yonetim-isletme-filter yonetim-siparis-filter" id="yonetimSiparisFilter" data-lokasyon-api="<?= e(url('/api/lokasyon.php')) ?>">
    <?php if ($filtreIsletmeId > 0): ?>
        <input type="hidden" name="isletme" value="<?= $filtreIsletmeId ?>">
    <?php endif; ?>
    <div class="form-group is-no">
        <label for="filtre_no">Sipariş no</label>
        <input class="crm-input" type="search" id="filtre_no" name="no" value="<?= e($filtreNo) ?>" placeholder="Örn. 120" inputmode="numeric">
    </div>
    <div class="form-group is-grow">
        <label for="filtre_musteri">Müşteri</label>
        <input class="crm-input" type="search" id="filtre_musteri" name="musteri" value="<?= e($filtreMusteri) ?>" placeholder="Müşteri adı">
    </div>
    <div class="form-group is-grow">
        <label for="filtre_isletme_adi">İşletme</label>
        <input class="crm-input" type="search" id="filtre_isletme_adi" name="isletme_adi" value="<?= e($filtreIsletme) ?>" placeholder="İşletme adı">
    </div>
    <div class="form-group is-date">
        <label for="filtre_tarih">Tarih</label>
        <input class="crm-input" type="date" id="filtre_tarih" name="tarih" value="<?= e($filtreTarih) ?>">
    </div>
    <div class="form-group is-loc">
        <label for="filtre_il">İl</label>
        <select class="crm-input" id="filtre_il" name="il">
            <option value="">Tümü</option>
            <?php foreach ($iller as $il): ?>
                <option value="<?= e($il) ?>" <?= $filtreIl === $il ? 'selected' : '' ?>><?= e($il) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group is-loc">
        <label for="filtre_ilce">İlçe</label>
        <select class="crm-input" id="filtre_ilce" name="ilce" <?= $filtreIl === '' ? 'disabled' : '' ?>>
            <option value="">Tümü</option>
            <?php foreach ($ilceler as $ilce): ?>
                <option value="<?= e($ilce) ?>" <?= $filtreIlce === $ilce ? 'selected' : '' ?>><?= e($ilce) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="yonetim-isletme-filter__actions">
        <button class="btn btn-primary btn-sm" type="submit">Ara</button>
        <?php if ($filtreAktif): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('/pages/yonetim/siparisler.php')) ?>">Temizle</a>
        <?php endif; ?>
    </div>
</form>

<p class="muted yonetim-isletme-filter__count">
    <?= count($rows) ?> sipariş
    <?php if ($filtreAktif): ?>gösteriliyor<?php else: ?>listeleniyor<?php endif; ?>
    <?php if (count($rows) >= 300): ?> · en fazla 300 kayıt<?php endif; ?>
</p>

<?php if (!$rows): ?>
    <div class="crm-empty">
        <strong>Sipariş bulunamadı</strong>
        <p class="muted">Bu aramaya uyan sipariş yok.</p>
        <?php if ($filtreAktif): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('/pages/yonetim/siparisler.php')) ?>">Aramayı temizle</a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="panel">
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>#</th>
                    <th>İşletme</th>
                    <th>Müşteri</th>
                    <th>İl / İlçe</th>
                    <th>Tutar</th>
                    <th>Ödeme</th>
                    <th>Durum</th>
                    <th>Tarih</th>
                    <th></th>
                </tr>
                </thead>
                <?php foreach ($rows as $row): ?>
                    <?php
                    $sid = (int) $row['id'];
                    $durum = (string) $row['durum'];
                    $durumSinif = $durum === 'beklemede' ? 'hazirlaniyor' : $durum;
                    $modu = (string) ($row['teslimat_modu'] ?? '');
                    $teslimatYazi = match ($modu) {
                        'platform' => 'Platform kurye',
                        'kendi' => 'İşletmenin kendi kuryesi',
                        default => 'Seçilmedi',
                    };
                    $pay = muhasebe_siparis_paylasim(
                        $row,
                        (float) ($row['komisyon_orani'] ?? 0),
                        (float) ($row['odeme_kesinti_orani'] ?? 0),
                        (float) ($row['kurye_ucreti'] ?? 0)
                    );
                    $siparisKalemleri = $kalemler[$sid] ?? [];
                    $kuryegoBagli = !empty($row['kuryego_entity_id']);
                    $kuryegoKullanim = $kuryegoBagli
                        ? ((int) ($row['kuryego_kullanim'] ?? 1) === 1 ? 'Aktif' : 'Pasif')
                        : 'Bağlı değil';
                    $hesap = (string) ($row['musteri_hesap'] ?? 'aktif') === 'askida' ? 'Askıda' : 'Aktif';
                    ?>
                    <tbody data-siparis-card>
                    <tr class="yonetim-siparis-row">
                        <td><?= $sid ?></td>
                        <td><?= e((string) $row['isletme_adi']) ?></td>
                        <td><?= e((string) $row['musteri_ad']) ?></td>
                        <td><?= e(trim((string) $row['isletme_il'] . ' / ' . (string) $row['isletme_ilce'], ' /')) ?></td>
                        <td><?= e(money((float) $row['toplam'])) ?></td>
                        <td><?= e(odeme_yontemi_label((string) $row['odeme_yontemi'])) ?><?= !empty($row['kart_son4']) ? ' ·••' . e((string) $row['kart_son4']) : '' ?></td>
                        <td><span class="badge badge-<?= e($durumSinif) ?>"><?= e(durum_label($durum)) ?></span></td>
                        <td><?= e(date('d.m.Y H:i', strtotime((string) $row['created_at']))) ?></td>
                        <td>
                            <button type="button" class="btn btn-ghost btn-sm" data-siparis-toggle aria-expanded="false">Detay</button>
                        </td>
                    </tr>
                    <tr class="yonetim-siparis-detail-row" data-siparis-panel hidden>
                        <td colspan="9">
                            <div class="yonetim-siparis-detail">
                                <div class="yonetim-siparis-detail__groups">
                                    <section>
                                        <h3>Sipariş</h3>
                                        <dl class="yonetim-siparis-dl">
                                            <dt>Sipariş no</dt>
                                            <dd>#<?= $sid ?></dd>
                                            <dt>Durum</dt>
                                            <dd><?= e(durum_label($durum)) ?></dd>
                                            <dt>Oluşturma</dt>
                                            <dd><?= e($tarihYaz($row['created_at'] ?? '')) ?></dd>
                                            <dt>Son güncelleme</dt>
                                            <dd><?= e($tarihYaz($row['updated_at'] ?? '')) ?></dd>
                                            <dt>Teslimat adresi</dt>
                                            <dd><?= e($yaz($row['teslimat_adresi'] ?? '')) ?></dd>
                                            <dt>Sipariş notu</dt>
                                            <dd><?= e($yaz($row['notlar'] ?? '')) ?></dd>
                                            <dt>Ödeme yöntemi</dt>
                                            <dd><?= e(odeme_yontemi_label((string) $row['odeme_yontemi'])) ?></dd>
                                            <dt>Kart son 4</dt>
                                            <dd><?= e($yaz($row['kart_son4'] ?? '')) ?></dd>
                                            <dt>Kupon kodu</dt>
                                            <dd><?= e($yaz($row['kupon_kodu'] ?? '')) ?></dd>
                                            <dt>İndirim</dt>
                                            <dd><?= e(money((float) ($row['indirim_tutari'] ?? 0))) ?></dd>
                                            <dt>Sipariş tutarı</dt>
                                            <dd><?= e(money((float) $row['toplam'])) ?></dd>
                                        </dl>
                                    </section>

                                    <section>
                                        <h3>Müşteri</h3>
                                        <dl class="yonetim-siparis-dl">
                                            <dt>Ad</dt>
                                            <dd><?= e($yaz($row['musteri_ad'] ?? '')) ?></dd>
                                            <dt>E-posta</dt>
                                            <dd><?php if (trim((string) ($row['musteri_email'] ?? '')) !== ''): ?><a href="mailto:<?= e((string) $row['musteri_email']) ?>"><?= e((string) $row['musteri_email']) ?></a><?php else: ?>—<?php endif; ?></dd>
                                            <dt>Telefon</dt>
                                            <dd><?php if (trim((string) ($row['musteri_telefon'] ?? '')) !== ''): ?><a href="tel:<?= e((string) $row['musteri_telefon']) ?>"><?= e((string) $row['musteri_telefon']) ?></a><?php else: ?>—<?php endif; ?></dd>
                                            <dt>Hesap</dt>
                                            <dd><?= e($hesap) ?></dd>
                                            <dt>Kayıtlı il</dt>
                                            <dd><?= e($yaz($row['musteri_il'] ?? '')) ?></dd>
                                            <dt>Kayıtlı ilçe</dt>
                                            <dd><?= e($yaz($row['musteri_ilce'] ?? '')) ?></dd>
                                            <dt>Kayıtlı mahalle</dt>
                                            <dd><?= e($yaz($row['musteri_mahalle'] ?? '')) ?></dd>
                                            <dt>Kayıtlı adres</dt>
                                            <dd><?= e($yaz($row['musteri_adres'] ?? '')) ?></dd>
                                        </dl>
                                    </section>

                                    <section>
                                        <h3>İşletme</h3>
                                        <dl class="yonetim-siparis-dl">
                                            <dt>İşletme</dt>
                                            <dd><?= e($yaz($row['isletme_adi'] ?? '')) ?></dd>
                                            <dt>Tür</dt>
                                            <dd><?= e($yaz($row['isletme_turu'] ?? '')) ?></dd>
                                            <dt>Yetkili</dt>
                                            <dd><?= e($yaz($row['yetkili_ad'] ?? '')) ?></dd>
                                            <dt>E-posta</dt>
                                            <dd><?php if (trim((string) ($row['isletme_email'] ?? '')) !== ''): ?><a href="mailto:<?= e((string) $row['isletme_email']) ?>"><?= e((string) $row['isletme_email']) ?></a><?php else: ?>—<?php endif; ?></dd>
                                            <dt>Telefon</dt>
                                            <dd><?php if (trim((string) ($row['isletme_telefon'] ?? '')) !== ''): ?><a href="tel:<?= e((string) $row['isletme_telefon']) ?>"><?= e((string) $row['isletme_telefon']) ?></a><?php else: ?>—<?php endif; ?></dd>
                                            <dt>Hesap durumu</dt>
                                            <dd><?= e(match ((string) ($row['isletme_durum'] ?? '')) {
                                                'aktif' => 'Aktif',
                                                'pasif' => 'Pasif',
                                                'beklemede' => 'Beklemede',
                                                default => $yaz($row['isletme_durum'] ?? ''),
                                            }) ?></dd>
                                            <dt>İl</dt>
                                            <dd><?= e($yaz($row['isletme_il'] ?? '')) ?></dd>
                                            <dt>İlçe</dt>
                                            <dd><?= e($yaz($row['isletme_ilce'] ?? '')) ?></dd>
                                            <dt>Mahalle</dt>
                                            <dd><?= e($yaz($row['isletme_mahalle'] ?? '')) ?></dd>
                                            <dt>Adres</dt>
                                            <dd><?= e($yaz($row['isletme_adres'] ?? '')) ?></dd>
                                            <dt>Harita</dt>
                                            <dd><?php if (trim((string) ($row['harita_link'] ?? '')) !== ''): ?><a href="<?= e((string) $row['harita_link']) ?>" target="_blank" rel="noopener"><?= e((string) $row['harita_link']) ?></a><?php else: ?>—<?php endif; ?></dd>
                                            <dt>Vergi no</dt>
                                            <dd><?= e($yaz($row['vergi_no'] ?? '')) ?></dd>
                                            <dt>Vergi dairesi</dt>
                                            <dd><?= e($yaz($row['vergi_dairesi'] ?? '')) ?></dd>
                                        </dl>
                                    </section>

                                    <section>
                                        <h3>Tutar paylaşımı</h3>
                                        <dl class="yonetim-siparis-dl">
                                            <dt>Komisyon oranı</dt>
                                            <dd><?= e($yuzdeYaz($row['komisyon_orani'] ?? 0)) ?></dd>
                                            <dt>Komisyon</dt>
                                            <dd><?= e(money($pay['komisyon'])) ?></dd>
                                            <dt>Ödeme altyapısı oranı</dt>
                                            <dd><?= e($yuzdeYaz($row['odeme_kesinti_orani'] ?? 0)) ?></dd>
                                            <dt>Ödeme altyapısı</dt>
                                            <dd><?= $pay['online'] ? e(money($pay['odeme'])) : 'Kullanılmadı' ?></dd>
                                            <dt>Kurye tarifesi</dt>
                                            <dd><?= e(money((float) ($row['kurye_ucreti'] ?? 0))) ?></dd>
                                            <dt>Kurye kesintisi</dt>
                                            <dd><?= $pay['platform_kurye'] ? e(money($pay['kurye'])) : 'Kullanılmadı' ?></dd>
                                            <dt>Platform payı</dt>
                                            <dd><?= e(money($pay['platform'])) ?></dd>
                                            <dt>İşletmeye kalan</dt>
                                            <dd><?= e(money($pay['isletmeye'])) ?></dd>
                                        </dl>
                                    </section>

                                    <section class="is-wide">
                                        <h3>Ürünler</h3>
                                        <?php if (!$siparisKalemleri): ?>
                                            <p class="muted">Bu siparişte ürün satırı yok.</p>
                                        <?php else: ?>
                                            <?php foreach ($siparisKalemleri as $kalem): ?>
                                                <dl class="yonetim-siparis-dl yonetim-siparis-kalem">
                                                    <dt>Ürün</dt>
                                                    <dd><?= e($yaz($kalem['urun_adi'] ?? '')) ?></dd>
                                                    <dt>Ürün no</dt>
                                                    <dd><?= (int) ($kalem['urun_id'] ?? 0) ?></dd>
                                                    <dt>Adet</dt>
                                                    <dd><?= (int) ($kalem['adet'] ?? 0) ?></dd>
                                                    <dt>Birim fiyat</dt>
                                                    <dd><?= e(money((float) ($kalem['birim_fiyat'] ?? 0))) ?></dd>
                                                    <dt>Seçenekler</dt>
                                                    <dd><?= e($yaz($kalem['secenekler'] ?? '')) ?></dd>
                                                    <dt>Satır tutarı</dt>
                                                    <dd><?= e(money((float) ($kalem['birim_fiyat'] ?? 0) * (int) ($kalem['adet'] ?? 0))) ?></dd>
                                                </dl>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </section>

                                    <section>
                                        <h3>Teslimat</h3>
                                        <dl class="yonetim-siparis-dl">
                                            <dt>Teslimat şekli</dt>
                                            <dd><?= e($teslimatYazi) ?></dd>
                                            <dt>Kurye çağrıldı</dt>
                                            <dd><?= e($tarihYaz($row['kurye_cagrildi_at'] ?? '')) ?></dd>
                                            <dt>Kurye aldı</dt>
                                            <dd><?= e($tarihYaz($row['kurye_alindi_at'] ?? '')) ?></dd>
                                            <dt>Kurye teslim etti</dt>
                                            <dd><?= e($tarihYaz($row['kurye_teslim_at'] ?? '')) ?></dd>
                                            <dt>KuryeGO teslimat no</dt>
                                            <dd><?= e($yaz($row['kuryego_delivery_id'] ?? '')) ?></dd>
                                            <dt>KuryeGO durumu</dt>
                                            <dd><?= e($yaz($row['kuryego_status'] ?? '')) ?></dd>
                                            <dt>Kurye adı</dt>
                                            <dd><?= e($yaz($row['kuryego_courier_name'] ?? '')) ?></dd>
                                            <dt>Kurye telefonu</dt>
                                            <dd><?php if (trim((string) ($row['kuryego_courier_phone'] ?? '')) !== ''): ?><a href="tel:<?= e((string) $row['kuryego_courier_phone']) ?>"><?= e((string) $row['kuryego_courier_phone']) ?></a><?php else: ?>—<?php endif; ?></dd>
                                            <dt>Kurye kazancı</dt>
                                            <dd><?= $row['kuryego_courier_earning'] === null || $row['kuryego_courier_earning'] === '' ? '—' : e(money((float) $row['kuryego_courier_earning'])) ?></dd>
                                            <dt>İşletme kurye ücreti</dt>
                                            <dd><?= $row['kuryego_business_fee'] === null || $row['kuryego_business_fee'] === '' ? '—' : e(money((float) $row['kuryego_business_fee'])) ?></dd>
                                            <dt>Son senkron</dt>
                                            <dd><?= e($tarihYaz($row['kuryego_synced_at'] ?? '')) ?></dd>
                                            <dt>İşletme KuryeGO</dt>
                                            <dd><?= e($kuryegoKullanim) ?></dd>
                                            <dt>KuryeGO e-posta</dt>
                                            <dd><?= e($yaz($row['kuryego_email'] ?? '')) ?></dd>
                                            <dt>KuryeGO hesap durumu</dt>
                                            <dd><?= e($yaz($row['isletme_kuryego_status'] ?? '')) ?></dd>
                                        </dl>
                                    </section>

                                    <section>
                                        <h3>Yorum</h3>
                                        <dl class="yonetim-siparis-dl">
                                            <dt>Yıldız</dt>
                                            <dd><?= isset($row['yildiz']) && $row['yildiz'] !== null && $row['yildiz'] !== '' ? (int) $row['yildiz'] . ' / 5' : '—' ?></dd>
                                            <dt>Yorum</dt>
                                            <dd><?= e($yaz($row['yorum'] ?? '')) ?></dd>
                                            <dt>Yorum tarihi</dt>
                                            <dd><?= e($tarihYaz($row['yorum_at'] ?? '')) ?></dd>
                                            <dt>İşletme cevabı</dt>
                                            <dd><?= e($yaz($row['cevap'] ?? '')) ?></dd>
                                            <dt>Cevap tarihi</dt>
                                            <dd><?= e($tarihYaz($row['cevap_at'] ?? '')) ?></dd>
                                        </dl>
                                    </section>
                                </div>
                            </div>
                        </td>
                    </tr>
                    </tbody>
                <?php endforeach; ?>
            </table>
        </div>
    </div>
<?php endif; ?>

<script>
(function () {
  document.querySelectorAll('[data-siparis-card]').forEach(function (card) {
    var btn = card.querySelector('[data-siparis-toggle]');
    var panel = card.querySelector('[data-siparis-panel]');
    var row = card.querySelector('.yonetim-siparis-row');
    if (!btn || !panel) return;
    btn.addEventListener('click', function () {
      var open = panel.hidden;
      panel.hidden = !open;
      btn.textContent = open ? 'Kapat' : 'Detay';
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (row) row.classList.toggle('is-open', open);
    });
  });

  var form = document.getElementById('yonetimSiparisFilter');
  if (!form) return;
  var api = form.getAttribute('data-lokasyon-api') || '';
  var ilSel = document.getElementById('filtre_il');
  var ilceSel = document.getElementById('filtre_ilce');
  if (!ilSel || !ilceSel || !api) return;

  function fillOptions(select, items, selected) {
    select.innerHTML = '';
    var all = document.createElement('option');
    all.value = '';
    all.textContent = 'Tümü';
    select.appendChild(all);
    (items || []).forEach(function (name) {
      var opt = document.createElement('option');
      opt.value = name;
      opt.textContent = name;
      if (selected && selected === name) opt.selected = true;
      select.appendChild(opt);
    });
  }

  ilSel.addEventListener('change', function () {
    var il = ilSel.value;
    ilceSel.disabled = !il;
    fillOptions(ilceSel, [], '');
    if (!il) return;
    fetch(api + '?tip=ilceler&il=' + encodeURIComponent(il), {
      headers: { 'Accept': 'application/json' }
    })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (!data || !data.ok) return;
        fillOptions(ilceSel, data.data || [], '');
        ilceSel.disabled = false;
      })
      .catch(function () {});
  });
})();
</script>

<?php require __DIR__ . '/../../includes/yonetim_footer.php'; ?>

<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('isletme');

$isletmeId = current_isletme_id($pdo);
if (!$isletmeId) {
    flash('error', 'İşletme bilgilerini tamamlamalısın.');
    redirect('/pages/auth/isletme_kayit.php?tamamla=1');
}

ensure_urun_kampanya_fiyat_column($pdo);
ensure_kampanya_plan($pdo);
ensure_indirim_tablolari($pdo);
ensure_isletme_kuponlari_table($pdo);

$tab = (string) ($_GET['tab'] ?? 'vitrin');
if (!in_array($tab, ['vitrin', 'indirim', 'kupon'], true)) {
    $tab = 'vitrin';
}

$redirectTab = static function (string $t): void {
    redirect('/pages/isletme/kampanyalar.php?tab=' . rawurlencode($t));
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $postTab = (string) ($_POST['tab'] ?? $tab);
    if (!in_array($postTab, ['vitrin', 'indirim', 'kupon'], true)) {
        $postTab = 'vitrin';
    }

    // —— Vitrin kampanyaları ——
    if ($action === 'vitrin_ekle') {
        $baslik = trim((string) ($_POST['baslik'] ?? ''));
        $aciklama = trim((string) ($_POST['aciklama'] ?? ''));
        $badge = trim((string) ($_POST['badge'] ?? ''));
        $renk = trim((string) ($_POST['renk'] ?? '#ff6a00'));
        if ($baslik === '') {
            flash('error', 'Kampanya başlığı zorunlu.');
            $redirectTab('vitrin');
        }
        if ($badge === '') {
            $badge = 'İndirim';
        }
        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $renk)) {
            $renk = '#ff6a00';
        }
        $aralik = kampanya_form_araligi($_POST);
        $kapsam = kampanya_form_kapsami($_POST);
        $urunIds = kampanya_form_urunleri($_POST);
        if ($kapsam === 'secili' && $urunIds === []) {
            flash('error', 'Seçili ürünlerde geçerli olsun istiyorsan en az bir ürün işaretle.');
            $redirectTab('vitrin');
        }
        $siraStmt = $pdo->prepare('SELECT COALESCE(MAX(sira), 0) + 1 FROM isletme_kampanyalar WHERE isletme_id = ?');
        $siraStmt->execute([$isletmeId]);
        $sira = (int) $siraStmt->fetchColumn();
        $indirim = kampanya_form_indirimi($_POST);
        if ($indirim === null) {
            flash('error', 'İndirimi yüzde (1-100) veya tutar olarak gir.');
            $redirectTab('vitrin');
        }
        if ($badge === 'İndirim' || $badge === '') {
            $otomatik = kampanya_indirim_metni($indirim['tip'], $indirim['deger']);
            if ($otomatik !== '') {
                $badge = $otomatik;
            }
        }
        $pdo->prepare(
            'INSERT INTO isletme_kampanyalar
             (isletme_id, baslik, aciklama, badge, renk, sira, baslangic, bitis, kapsam, indirim_tip, indirim_deger, aktif)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
        )->execute([
            $isletmeId,
            $baslik,
            $aciklama !== '' ? $aciklama : null,
            mb_substr($badge, 0, 40),
            $renk,
            $sira,
            $aralik['baslangic'],
            $aralik['bitis'],
            $kapsam,
            $indirim['tip'],
            $indirim['deger'],
        ]);
        $yeniId = (int) $pdo->lastInsertId();
        if ($kapsam === 'secili') {
            kampanya_urun_bagla($pdo, 'isletme_kampanya_urunleri', 'kampanya_id', $yeniId, $isletmeId, $urunIds);
        }
        flash('success', 'Vitrin kampanyası eklendi.');
        $redirectTab('vitrin');
    }

    if ($action === 'vitrin_guncelle') {
        $id = (int) ($_POST['id'] ?? 0);
        $baslik = trim((string) ($_POST['baslik'] ?? ''));
        $aciklama = trim((string) ($_POST['aciklama'] ?? ''));
        $badge = trim((string) ($_POST['badge'] ?? 'İndirim'));
        $renk = trim((string) ($_POST['renk'] ?? '#ff6a00'));
        $aktif = isset($_POST['aktif']) ? 1 : 0;
        if ($id < 1 || $baslik === '') {
            flash('error', 'Geçersiz kampanya.');
            $redirectTab('vitrin');
        }
        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $renk)) {
            $renk = '#ff6a00';
        }
        $aralik = kampanya_form_araligi($_POST);
        $kapsam = kampanya_form_kapsami($_POST);
        $urunIds = kampanya_form_urunleri($_POST);
        if ($kapsam === 'secili' && $urunIds === []) {
            flash('error', 'Seçili ürünlerde geçerli olsun istiyorsan en az bir ürün işaretle.');
            $redirectTab('vitrin');
        }
        $indirim = kampanya_form_indirimi($_POST);
        if ($indirim === null) {
            flash('error', 'İndirimi yüzde (1-100) veya tutar olarak gir.');
            $redirectTab('vitrin');
        }
        $rozet = $badge !== '' ? $badge : 'İndirim';
        if ($rozet === 'İndirim') {
            $otomatik = kampanya_indirim_metni($indirim['tip'], $indirim['deger']);
            if ($otomatik !== '') {
                $rozet = $otomatik;
            }
        }
        $pdo->prepare(
            'UPDATE isletme_kampanyalar
             SET baslik = ?, aciklama = ?, badge = ?, renk = ?, baslangic = ?, bitis = ?, kapsam = ?, indirim_tip = ?, indirim_deger = ?, aktif = ?
             WHERE id = ? AND isletme_id = ?'
        )->execute([
            $baslik,
            $aciklama !== '' ? $aciklama : null,
            mb_substr($rozet, 0, 40),
            $renk,
            $aralik['baslangic'],
            $aralik['bitis'],
            $kapsam,
            $indirim['tip'],
            $indirim['deger'],
            $aktif,
            $id,
            $isletmeId,
        ]);
        kampanya_urun_bagla(
            $pdo,
            'isletme_kampanya_urunleri',
            'kampanya_id',
            $id,
            $isletmeId,
            $kapsam === 'secili' ? $urunIds : []
        );
        flash('success', 'Kampanya güncellendi.');
        $redirectTab('vitrin');
    }

    if ($action === 'vitrin_aktif') {
        $id = (int) ($_POST['id'] ?? 0);
        $aktif = isset($_POST['aktif']) ? 1 : 0;
        if ($id < 1) {
            flash('error', 'Geçersiz kampanya.');
            $redirectTab('vitrin');
        }
        $pdo->prepare('UPDATE isletme_kampanyalar SET aktif = ? WHERE id = ? AND isletme_id = ?')
            ->execute([$aktif, $id, $isletmeId]);
        flash('success', $aktif === 1 ? 'Kampanya aktif edildi.' : 'Kampanya pasif edildi.');
        $redirectTab('vitrin');
    }

    if ($action === 'vitrin_sil') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM isletme_kampanyalar WHERE id = ? AND isletme_id = ?')
            ->execute([$id, $isletmeId]);
        flash('success', 'Kampanya silindi.');
        $redirectTab('vitrin');
    }

    // —— Ürün indirimleri ——
    if ($action === 'indirim_kaydet') {
        $urunId = (int) ($_POST['urun_id'] ?? 0);
        $raw = trim((string) ($_POST['kampanya_fiyat'] ?? ''));
        $own = $pdo->prepare('SELECT id, fiyat FROM urunler WHERE id = ? AND isletme_id = ? LIMIT 1');
        $own->execute([$urunId, $isletmeId]);
        $urun = $own->fetch();
        if (!$urun) {
            flash('error', 'Ürün bulunamadı.');
            $redirectTab('indirim');
        }
        if ($raw === '') {
            $pdo->prepare('UPDATE urunler SET kampanya_fiyat = NULL WHERE id = ? AND isletme_id = ?')
                ->execute([$urunId, $isletmeId]);
            flash('success', 'İndirim kaldırıldı.');
            $redirectTab('indirim');
        }
        $kf = (float) str_replace(',', '.', $raw);
        $normal = (float) $urun['fiyat'];
        if ($kf <= 0 || $kf >= $normal) {
            flash('error', 'Kampanya fiyatı normal fiyattan düşük ve 0’dan büyük olmalı.');
            $redirectTab('indirim');
        }
        $pdo->prepare('UPDATE urunler SET kampanya_fiyat = ? WHERE id = ? AND isletme_id = ?')
            ->execute([round($kf, 2), $urunId, $isletmeId]);
        flash('success', 'Ürün indirimi kaydedildi.');
        $redirectTab('indirim');
    }

    if ($action === 'indirim_ekle' || $action === 'indirim_guncelle') {
        $baslik = trim((string) ($_POST['baslik'] ?? ''));
        $tip = (string) ($_POST['tip'] ?? 'yuzde');
        $deger = (float) str_replace(',', '.', (string) ($_POST['deger'] ?? '0'));
        $aralik = kampanya_form_araligi($_POST);
        $kapsam = kampanya_form_kapsami($_POST);
        $urunIds = kampanya_form_urunleri($_POST);
        $aktif = $action === 'indirim_ekle' ? 1 : (isset($_POST['aktif']) ? 1 : 0);
        $id = (int) ($_POST['id'] ?? 0);
        if (!in_array($tip, ['yuzde', 'tutar'], true)) {
            $tip = 'yuzde';
        }
        if ($baslik === '') {
            flash('error', 'İndirim başlığı zorunlu.');
            $redirectTab('indirim');
        }
        if ($deger <= 0 || ($tip === 'yuzde' && $deger > 100)) {
            flash('error', 'Geçersiz indirim değeri.');
            $redirectTab('indirim');
        }
        if ($kapsam === 'secili' && $urunIds === []) {
            flash('error', 'Seçili ürünlerde geçerli olsun istiyorsan en az bir ürün işaretle.');
            $redirectTab('indirim');
        }
        if ($action === 'indirim_ekle') {
            $pdo->prepare(
                'INSERT INTO isletme_indirimler (isletme_id, baslik, tip, deger, kapsam, baslangic, bitis, aktif)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 1)'
            )->execute([
                $isletmeId,
                mb_substr($baslik, 0, 120),
                $tip,
                round($deger, 2),
                $kapsam,
                $aralik['baslangic'],
                $aralik['bitis'],
            ]);
            $yeniId = (int) $pdo->lastInsertId();
            if ($kapsam === 'secili') {
                kampanya_urun_bagla($pdo, 'isletme_indirim_urunleri', 'indirim_id', $yeniId, $isletmeId, $urunIds);
            }
            flash('success', 'İndirim kampanyası eklendi.');
        } else {
            if ($id < 1) {
                flash('error', 'Geçersiz indirim.');
                $redirectTab('indirim');
            }
            $pdo->prepare(
                'UPDATE isletme_indirimler
                 SET baslik = ?, tip = ?, deger = ?, kapsam = ?, baslangic = ?, bitis = ?, aktif = ?
                 WHERE id = ? AND isletme_id = ?'
            )->execute([
                mb_substr($baslik, 0, 120),
                $tip,
                round($deger, 2),
                $kapsam,
                $aralik['baslangic'],
                $aralik['bitis'],
                $aktif,
                $id,
                $isletmeId,
            ]);
            kampanya_urun_bagla(
                $pdo,
                'isletme_indirim_urunleri',
                'indirim_id',
                $id,
                $isletmeId,
                $kapsam === 'secili' ? $urunIds : []
            );
            flash('success', 'İndirim güncellendi.');
        }
        $redirectTab('indirim');
    }

    if ($action === 'indirim_sil') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM isletme_indirimler WHERE id = ? AND isletme_id = ?')
            ->execute([$id, $isletmeId]);
        flash('success', 'İndirim silindi.');
        $redirectTab('indirim');
    }

    // —— Kuponlar ——
    if ($action === 'kupon_ekle') {
        $kod = strtoupper(preg_replace('/\s+/', '', (string) ($_POST['kod'] ?? '')) ?? '');
        $etiket = trim((string) ($_POST['etiket'] ?? ''));
        $tip = (string) ($_POST['tip'] ?? 'yuzde');
        $deger = (float) str_replace(',', '.', (string) ($_POST['deger'] ?? '0'));
        $minSepet = (float) str_replace(',', '.', (string) ($_POST['min_sepet'] ?? '0'));
        $limitRaw = trim((string) ($_POST['kullanim_limiti'] ?? ''));
        $expires = trim((string) ($_POST['expires_at'] ?? ''));

        if (!in_array($tip, ['yuzde', 'tutar'], true)) {
            $tip = 'yuzde';
        }
        if ($kod === '' || strlen($kod) < 3) {
            flash('error', 'Kupon kodu en az 3 karakter olmalı.');
            $redirectTab('kupon');
        }
        if ($etiket === '') {
            $etiket = $kod;
        }
        if ($deger <= 0 || ($tip === 'yuzde' && $deger > 100)) {
            flash('error', 'Geçersiz indirim değeri.');
            $redirectTab('kupon');
        }
        if ($expires === '') {
            flash('error', 'Son kullanma tarihi zorunlu.');
            $redirectTab('kupon');
        }
        $expiresAt = date('Y-m-d H:i:s', strtotime($expires . ' 23:59:59') ?: time());
        $limit = $limitRaw === '' ? null : max(1, (int) $limitRaw);

        try {
            $pdo->prepare(
                'INSERT INTO isletme_kuponlari
                 (isletme_id, kod, etiket, tip, deger, min_sepet, kullanim_limiti, expires_at, aktif)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)'
            )->execute([
                $isletmeId,
                mb_substr($kod, 0, 24),
                mb_substr($etiket, 0, 80),
                $tip,
                round($deger, 2),
                max(0, round($minSepet, 2)),
                $limit,
                $expiresAt,
            ]);
            flash('success', 'Kupon tanımlandı.');
        } catch (Throwable $e) {
            flash('error', 'Kupon eklenemedi. Kod başka bir yerde kullanılıyor olabilir.');
        }
        $redirectTab('kupon');
    }

    if ($action === 'kupon_guncelle') {
        $id = (int) ($_POST['id'] ?? 0);
        $etiket = trim((string) ($_POST['etiket'] ?? ''));
        $tip = (string) ($_POST['tip'] ?? 'yuzde');
        $deger = (float) str_replace(',', '.', (string) ($_POST['deger'] ?? '0'));
        $minSepet = (float) str_replace(',', '.', (string) ($_POST['min_sepet'] ?? '0'));
        $limitRaw = trim((string) ($_POST['kullanim_limiti'] ?? ''));
        $expires = trim((string) ($_POST['expires_at'] ?? ''));
        $aktif = isset($_POST['aktif']) ? 1 : 0;

        if (!in_array($tip, ['yuzde', 'tutar'], true) || $id < 1) {
            flash('error', 'Geçersiz kupon.');
            $redirectTab('kupon');
        }
        if ($etiket === '' || $deger <= 0 || ($tip === 'yuzde' && $deger > 100) || $expires === '') {
            flash('error', 'Kupon bilgilerini kontrol et.');
            $redirectTab('kupon');
        }
        $expiresAt = date('Y-m-d H:i:s', strtotime($expires . ' 23:59:59') ?: time());
        $limit = $limitRaw === '' ? null : max(1, (int) $limitRaw);

        $pdo->prepare(
            'UPDATE isletme_kuponlari
             SET etiket = ?, tip = ?, deger = ?, min_sepet = ?, kullanim_limiti = ?, expires_at = ?, aktif = ?
             WHERE id = ? AND isletme_id = ?'
        )->execute([
            mb_substr($etiket, 0, 80),
            $tip,
            round($deger, 2),
            max(0, round($minSepet, 2)),
            $limit,
            $expiresAt,
            $aktif,
            $id,
            $isletmeId,
        ]);
        flash('success', 'Kupon güncellendi.');
        $redirectTab('kupon');
    }

    if ($action === 'kupon_sil') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM isletme_kuponlari WHERE id = ? AND isletme_id = ?')
            ->execute([$id, $isletmeId]);
        flash('success', 'Kupon silindi.');
        $redirectTab('kupon');
    }

    $redirectTab($postTab);
}

$vitrinler = $pdo->prepare(
    'SELECT * FROM isletme_kampanyalar WHERE isletme_id = ? ORDER BY sira ASC, id DESC'
);
$vitrinler->execute([$isletmeId]);
$vitrinList = $vitrinler->fetchAll();

$indirimler = $pdo->prepare(
    'SELECT * FROM isletme_indirimler WHERE isletme_id = ? ORDER BY aktif DESC, id DESC'
);
$indirimler->execute([$isletmeId]);
$indirimList = $indirimler->fetchAll();

$urunler = $pdo->prepare(
    'SELECT u.id, u.ad, u.fiyat, u.kampanya_fiyat, u.aktif, k.ad AS kategori_adi
     FROM urunler u
     JOIN kategoriler k ON k.id = u.kategori_id
     WHERE u.isletme_id = ?
     ORDER BY u.aktif DESC, k.sira ASC, u.sira ASC, u.ad ASC'
);
$urunler->execute([$isletmeId]);
$urunList = $urunler->fetchAll();

$urunGruplari = [];
foreach ($urunList as $u) {
    $urunGruplari[(string) $u['kategori_adi']][] = $u;
}

$vitrinUrunMap = [];
if ($vitrinList) {
    $vitrinIds = array_map(static fn (array $k): int => (int) $k['id'], $vitrinList);
    $baglar = $pdo->query(
        'SELECT kampanya_id, urun_id FROM isletme_kampanya_urunleri WHERE kampanya_id IN (' . implode(',', $vitrinIds) . ')'
    )->fetchAll();
    foreach ($baglar as $bag) {
        $vitrinUrunMap[(int) $bag['kampanya_id']][] = (int) $bag['urun_id'];
    }
}

$indirimUrunMap = [];
if ($indirimList) {
    $indirimIds = array_map(static fn (array $k): int => (int) $k['id'], $indirimList);
    $baglar = $pdo->query(
        'SELECT indirim_id, urun_id FROM isletme_indirim_urunleri WHERE indirim_id IN (' . implode(',', $indirimIds) . ')'
    )->fetchAll();
    foreach ($baglar as $bag) {
        $indirimUrunMap[(int) $bag['indirim_id']][] = (int) $bag['urun_id'];
    }
}

$kuponlar = $pdo->prepare(
    'SELECT * FROM isletme_kuponlari WHERE isletme_id = ? ORDER BY aktif DESC, id DESC'
);
$kuponlar->execute([$isletmeId]);
$kuponList = $kuponlar->fetchAll();

function kampanya_tarih_kutusu(?string $bas, ?string $bit): void
{
    $sure = kampanya_sure_gun($bas, $bit);
    ?>
    <div class="form-group form-group--full" data-kampanya-tarih>
        <span class="kampanya-field-label">Tarih ve süre</span>
        <div class="kampanya-tarih">
            <div class="form-group">
                <label>Başlangıç</label>
                <input class="crm-input" type="date" name="baslangic" value="<?= e((string) $bas) ?>" data-tarih-bas>
            </div>
            <div class="form-group">
                <label>Süre (gün)</label>
                <input class="crm-input" type="number" name="sure_gun" min="1" placeholder="Süresiz" value="<?= e($sure) ?>" data-tarih-sure>
            </div>
            <div class="form-group">
                <label>Bitiş</label>
                <input class="crm-input" type="date" name="bitis" value="<?= e((string) $bit) ?>" data-tarih-bit>
            </div>
        </div>
    </div>
    <?php
}

function kampanya_renk_kutusu(string $renk, array $renkler): void
{
    $renk = strtolower($renk);
    ?>
    <div class="form-group form-group--full">
        <label>Renk</label>
        <div class="color-pick">
            <label class="color-pick__swatch" title="Renk seç">
                <input type="color" name="renk" value="<?= e($renk) ?>" data-color-input>
                <span class="color-pick__chip" data-color-chip style="background:<?= e($renk) ?>"></span>
            </label>
            <input class="crm-input color-pick__hex" type="text" value="<?= e(strtoupper($renk)) ?>" maxlength="7" spellcheck="false" data-color-hex aria-label="Renk kodu">
            <div class="color-pick__presets">
                <?php foreach ($renkler as $hex): ?>
                    <button type="button" class="color-pick__preset<?= strcasecmp($hex, $renk) === 0 ? ' is-active' : '' ?>" data-hex="<?= e($hex) ?>" style="background:<?= e($hex) ?>" aria-label="<?= e($hex) ?>"></button>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php
}

function kampanya_urun_kutusu(array $gruplar, string $kapsam, array $secili): void
{
    $seciliSet = array_fill_keys($secili, true);
    $seciliMi = $kapsam === 'secili';
    ?>
    <div class="form-group form-group--full" data-kapsam-kutu>
        <span class="kampanya-field-label">Geçerli ürünler</span>
        <div class="kampanya-kapsam__opts" role="radiogroup" aria-label="Geçerli ürünler">
            <label class="kampanya-choice">
                <input type="radio" name="kapsam" value="hepsi" <?= $seciliMi ? '' : 'checked' ?>>
                <span>Tüm ürünlerde geçerli</span>
            </label>
            <label class="kampanya-choice">
                <input type="radio" name="kapsam" value="secili" <?= $seciliMi ? 'checked' : '' ?>>
                <span>Seçili ürünlerde geçerli</span>
            </label>
        </div>
        <div class="kampanya-urunler" data-urun-liste <?= $seciliMi ? '' : 'hidden' ?>>
            <?php if (!$gruplar): ?>
                <p class="muted" style="margin:0">Henüz ürün yok. Önce menüye ürün ekle.</p>
            <?php else: ?>
                <?php foreach ($gruplar as $katAdi => $katUrunleri): ?>
                    <p class="kampanya-urunler__kat"><?= e((string) $katAdi) ?></p>
                    <?php foreach ($katUrunleri as $u): ?>
                        <label class="kampanya-urunler__item">
                            <input type="checkbox" name="urun_ids[]" value="<?= (int) $u['id'] ?>" <?= isset($seciliSet[(int) $u['id']]) ? 'checked' : '' ?>>
                            <span><?= e((string) $u['ad']) ?></span>
                            <small><?= e(money((float) $u['fiyat'])) ?></small>
                        </label>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

$pageTitle = 'Kampanyalar';
$isletmeNav = 'kampanyalar';
require __DIR__ . '/../../includes/isletme_header.php';

$tabUrl = static function (string $t): string {
    return url('/pages/isletme/kampanyalar.php?tab=' . rawurlencode($t));
};
?>

<p class="crm-lead">Vitrin kampanyası, ürün indirimi ve kupon kodu tanımlayabilirsin. Müşteri vitrininde ve sepette yansır.</p>

<div class="crm-filter-bar crm-filter-bar--orders" style="margin-bottom:1.25rem">
    <div class="crm-filter-bar__chips" role="tablist" aria-label="Kampanya bölümleri">
        <a class="crm-filter-chip<?= $tab === 'vitrin' ? ' is-active' : '' ?>" href="<?= e($tabUrl('vitrin')) ?>">Vitrin kampanyaları <span><?= count($vitrinList) ?></span></a>
        <a class="crm-filter-chip<?= $tab === 'indirim' ? ' is-active' : '' ?>" href="<?= e($tabUrl('indirim')) ?>">Ürün indirimleri <span><?= count($indirimList) ?></span></a>
        <a class="crm-filter-chip<?= $tab === 'kupon' ? ' is-active' : '' ?>" href="<?= e($tabUrl('kupon')) ?>">Kuponlar <span><?= count($kuponList) ?></span></a>
    </div>
</div>

<?php
$kampanyaRenkler = ['#ff6a00', '#e85d04', '#d00000', '#1a1a1a', '#0f7a42', '#1d4ed8', '#7c3aed', '#db2777'];
?>
<?php if ($tab === 'vitrin'): ?>
    <div class="panel kampanya-studio" data-kampanya-studio style="margin-bottom:1rem">
        <form method="post" class="kampanya-studio__form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="vitrin_ekle">
            <input type="hidden" name="tab" value="vitrin">
            <div class="kampanya-studio__main">
                <div class="section-title-row">
                    <h2>Yeni vitrin kampanyası</h2>
                    <button type="button" class="help-pop" data-help="help-vitrin" aria-label="Vitrin kampanyası ne işe yarar?">
                        <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M12 11v6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><circle cx="12" cy="7.5" r="1" fill="currentColor"/></svg>
                    </button>
                </div>
                <p class="muted" style="margin-top:0">Ana sayfadaki renkli kart. İstediğin kadar ekleyebilirsin; kayıtlar altta listelenir.</p>
                <div class="form-grid form-grid--2">
                    <div class="form-group">
                        <label>Başlık</label>
                        <input class="crm-input" type="text" name="baslik" required maxlength="120" placeholder="Örn: İçeceklerde fırsat" data-kampanya-baslik>
                    </div>
                    <div class="form-group">
                        <label>Rozet</label>
                        <input class="crm-input" type="text" name="badge" maxlength="40" placeholder="Boşsa indirimden dolar" data-kampanya-badge>
                    </div>
                    <div class="form-group">
                        <label>İndirim tipi</label>
                        <select class="crm-input" name="indirim_tip" data-indirim-tip>
                            <option value="yuzde">Yüzde (%)</option>
                            <option value="tutar">Tutar (₺)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>İndirim</label>
                        <input class="crm-input" type="number" name="indirim_deger" step="0.01" min="0.01" required placeholder="20" data-indirim-deger>
                    </div>
                    <div class="form-group form-group--full">
                        <label>Açıklama</label>
                        <input class="crm-input" type="text" name="aciklama" maxlength="200" placeholder="Kısa açıklama" data-kampanya-aciklama>
                    </div>
                    <?php kampanya_urun_kutusu($urunGruplari, 'hepsi', []); ?>
                    <div class="kampanya-studio__actions">
                        <button class="btn btn-primary" type="submit">Ekle</button>
                    </div>
                </div>
            </div>
            <aside class="kampanya-studio__preview" aria-label="Kampanya önizleme">
                <p class="kampanya-studio__label">Vitrin önizleme</p>
                <div class="campaign-card kampanya-preview-card" data-preview-card style="--campaign-accent:#ff6a00">
                    <span class="campaign-card__badge" data-preview-badge>İndirim</span>
                    <span class="campaign-card__body">
                        <strong data-preview-title>Kampanya başlığı</strong>
                        <small data-preview-desc>Kampanya açıklaması</small>
                    </span>
                    <span class="campaign-card__go" aria-hidden="true">→</span>
                </div>
                <p class="kampanya-studio__label">Rozet</p>
                <span class="kampanya-badge-preview" data-preview-chip style="background:#ff6a00">İndirim</span>
                <div class="kampanya-preview-extra">
                    <?php kampanya_tarih_kutusu(null, null); ?>
                    <?php kampanya_renk_kutusu('#ff6a00', $kampanyaRenkler); ?>
                </div>
            </aside>
        </form>
    </div>

    <div class="section-title-row section-title-row--list">
        <h2>Kayıtlı vitrin kampanyaları</h2>
        <button type="button" class="help-pop" data-help="help-vitrin-liste" aria-label="Alttaki liste ne işe yarar?">
            <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M12 11v6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><circle cx="12" cy="7.5" r="1" fill="currentColor"/></svg>
        </button>
        <span class="kampanya-count"><?= count($vitrinList) ?></span>
    </div>
    <p class="muted kampanya-list-lead">Birden fazla kampanya oluşturulabilir. Hepsi burada durur; tarih dışındakiler müşteri vitrininde görünmez.</p>

    <?php if (!$vitrinList): ?>
        <div class="crm-empty"><strong>Vitrin kampanyası yok</strong><p class="muted">Yukarıdan ilk kampanyanı ekle.</p></div>
    <?php else: ?>
        <div class="kampanya-list">
            <?php
            $urunAdlari = [];
            foreach ($urunList as $u) {
                $urunAdlari[(int) $u['id']] = (string) $u['ad'];
            }
            ?>
            <?php foreach ($vitrinList as $k): ?>
                <?php
                $renk = (string) ($k['renk'] ?: '#ff6a00');
                $badge = (string) ($k['badge'] ?: 'İndirim');
                $bas = (string) ($k['baslangic'] ?? '');
                $bit = (string) ($k['bitis'] ?? '');
                $kapsam = (string) ($k['kapsam'] ?? 'hepsi') === 'secili' ? 'secili' : 'hepsi';
                $seciliUrunler = $vitrinUrunMap[(int) $k['id']] ?? [];
                $vitrinde = (int) $k['aktif'] === 1 && kampanya_simdi_gecerli($bas !== '' ? $bas : null, $bit !== '' ? $bit : null);
                $indirimMetin = kampanya_indirim_metni((string) ($k['indirim_tip'] ?? 'yuzde'), (float) ($k['indirim_deger'] ?? 0));
                if ($indirimMetin === '') {
                    $indirimMetin = $badge;
                }
                $bitisMetin = $bit !== '' ? date('d.m.Y', strtotime($bit)) : 'Süresiz';
                $baslangicMetin = $bas !== '' ? date('d.m.Y', strtotime($bas)) : 'Hemen';
                $seciliAdlar = [];
                foreach ($seciliUrunler as $uid) {
                    if (isset($urunAdlari[$uid])) {
                        $seciliAdlar[] = $urunAdlari[$uid];
                    }
                }
                $urunMetin = $kapsam === 'secili'
                    ? ($seciliAdlar !== [] ? implode(', ', $seciliAdlar) : 'Seçili ürün yok')
                    : 'Tüm ürünler';
                ?>
                <article class="kampanya-kayit" data-kampanya-studio>
                    <div class="kampanya-kayit-head kampanya-kayit-head--tools">
                        <strong><?= e((string) $k['baslik']) ?></strong>
                        <span><?= e($indirimMetin) ?></span>
                        <span>Bitiş: <?= e($bitisMetin) ?></span>
                        <span class="<?= $vitrinde ? 'is-live' : 'is-off' ?>"><?= $vitrinde ? 'Vitrinde' : 'Vitrinde değil' ?></span>
                        <div class="kampanya-kayit__actions">
                            <form method="post" class="kampanya-kayit__switch">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="vitrin_aktif">
                                <input type="hidden" name="tab" value="vitrin">
                                <input type="hidden" name="id" value="<?= (int) $k['id'] ?>">
                                <label class="kampanya-toggle kampanya-toggle--inline">
                                    <input type="checkbox" name="aktif" value="1" <?= (int) $k['aktif'] === 1 ? 'checked' : '' ?> onchange="this.form.submit()">
                                    <span><em class="is-on">Aktif</em><em class="is-off">Pasif</em></span>
                                </label>
                            </form>
                            <button type="button" class="btn btn-ghost btn-sm" data-help="help-kampanya-<?= (int) $k['id'] ?>">Bilgilendirme</button>
                            <button type="button" class="btn btn-ghost btn-sm" data-kampanya-edit aria-expanded="false">Düzenle</button>
                        </div>
                    </div>
                    <div class="kampanya-kayit__panel" data-kampanya-panel hidden>
                    <form method="post" class="form-grid form-grid--2 kampanya-kayit__form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="vitrin_guncelle">
                        <input type="hidden" name="tab" value="vitrin">
                        <input type="hidden" name="id" value="<?= (int) $k['id'] ?>">
                        <div class="form-group">
                            <label>Başlık</label>
                            <input class="crm-input" type="text" name="baslik" value="<?= e((string) $k['baslik']) ?>" required data-kampanya-baslik>
                        </div>
                        <div class="form-group">
                            <label>Rozet</label>
                            <input class="crm-input" type="text" name="badge" value="<?= e($badge) ?>" data-kampanya-badge>
                        </div>
                        <div class="form-group">
                            <label>İndirim tipi</label>
                            <select class="crm-input" name="indirim_tip" data-indirim-tip>
                                <option value="yuzde" <?= (string) ($k['indirim_tip'] ?? 'yuzde') === 'yuzde' ? 'selected' : '' ?>>Yüzde (%)</option>
                                <option value="tutar" <?= (string) ($k['indirim_tip'] ?? '') === 'tutar' ? 'selected' : '' ?>>Tutar (₺)</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>İndirim</label>
                            <input class="crm-input" type="number" name="indirim_deger" step="0.01" min="0.01" required value="<?= (float) ($k['indirim_deger'] ?? 0) > 0 ? e((string) $k['indirim_deger']) : '' ?>" placeholder="20" data-indirim-deger>
                        </div>
                        <div class="form-group form-group--full">
                            <label>Açıklama</label>
                            <input class="crm-input" type="text" name="aciklama" value="<?= e((string) ($k['aciklama'] ?? '')) ?>" data-kampanya-aciklama>
                        </div>
                        <?php kampanya_tarih_kutusu($bas !== '' ? $bas : null, $bit !== '' ? $bit : null); ?>
                        <?php kampanya_renk_kutusu($renk, $kampanyaRenkler); ?>
                        <?php kampanya_urun_kutusu($urunGruplari, $kapsam, $seciliUrunler); ?>
                        <div class="kampanya-studio__actions">
                            <label class="kampanya-toggle">
                                <input type="checkbox" name="aktif" value="1" <?= (int) $k['aktif'] === 1 ? 'checked' : '' ?>>
                                <span>Aktif</span>
                            </label>
                            <button class="btn btn-primary btn-sm" type="submit">Kaydet</button>
                            <button class="btn btn-ghost btn-sm" type="submit" form="silVitrin-<?= (int) $k['id'] ?>" data-confirm="Kampanya silinsin mi?">Sil</button>
                        </div>
                    </form>
                    <form method="post" id="silVitrin-<?= (int) $k['id'] ?>" hidden>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="vitrin_sil">
                        <input type="hidden" name="tab" value="vitrin">
                        <input type="hidden" name="id" value="<?= (int) $k['id'] ?>">
                    </form>
                    </div>
                </article>
                <div class="help-layer" id="help-kampanya-<?= (int) $k['id'] ?>" hidden>
                    <div class="help-layer__card" role="dialog" aria-modal="true" aria-labelledby="help-kampanya-title-<?= (int) $k['id'] ?>">
                        <button type="button" class="help-layer__close" data-help-close aria-label="Kapat">×</button>
                        <h3 id="help-kampanya-title-<?= (int) $k['id'] ?>"><?= e((string) $k['baslik']) ?></h3>
                        <dl class="kampanya-detay">
                            <div><dt>İndirim</dt><dd><?= e($indirimMetin) ?></dd></div>
                            <div><dt>Rozet</dt><dd><?= e($badge) ?></dd></div>
                            <div><dt>Açıklama</dt><dd><?= e(trim((string) ($k['aciklama'] ?? '')) !== '' ? (string) $k['aciklama'] : '—') ?></dd></div>
                            <div><dt>Başlangıç</dt><dd><?= e($baslangicMetin) ?></dd></div>
                            <div><dt>Bitiş</dt><dd><?= e($bitisMetin) ?></dd></div>
                            <div><dt>Ürünler</dt><dd><?= e($urunMetin) ?></dd></div>
                            <div><dt>Durum</dt><dd><?= $vitrinde ? 'Vitrinde görünüyor' : ((int) $k['aktif'] === 1 ? 'Tarih aralığı dışında' : 'Pasif') ?></dd></div>
                        </dl>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <script>
    (function () {
      const fallback = 'Kampanya açıklaması';
      document.querySelectorAll('[data-kampanya-studio]').forEach(function (studio) {
        const colorInput = studio.querySelector('[data-color-input]');
        const hexInput = studio.querySelector('[data-color-hex]');
        const chip = studio.querySelector('[data-color-chip]');
        const card = studio.querySelector('[data-preview-card]');
        const badgeEl = studio.querySelector('[data-preview-badge]');
        const chipEl = studio.querySelector('[data-preview-chip]');
        const titleEl = studio.querySelector('[data-preview-title]');
        const descEl = studio.querySelector('[data-preview-desc]');
        const baslik = studio.querySelector('[data-kampanya-baslik]');
        const aciklama = studio.querySelector('[data-kampanya-aciklama]');
        const badgeField = studio.querySelector('[data-kampanya-badge]');
        const indirimTip = studio.querySelector('[data-indirim-tip]');
        const indirimDeger = studio.querySelector('[data-indirim-deger]');
        const presets = studio.querySelectorAll('[data-hex]');
        if (!colorInput || !hexInput) return;

        const paint = function (hex) {
          const value = String(hex || '').trim();
          if (!/^#[0-9a-fA-F]{6}$/.test(value)) return;
          const upper = value.toUpperCase();
          colorInput.value = upper;
          hexInput.value = upper;
          if (chip) chip.style.background = upper;
          if (card) card.style.setProperty('--campaign-accent', upper);
          if (chipEl) chipEl.style.background = upper;
          presets.forEach(function (btn) {
            btn.classList.toggle('is-active', String(btn.getAttribute('data-hex') || '').toUpperCase() === upper);
          });
        };

        const syncText = function () {
          let badge = badgeField && badgeField.value.trim();
          if (!badge && indirimDeger) {
            const n = parseFloat(String(indirimDeger.value).replace(',', '.'));
            const tip = indirimTip ? indirimTip.value : 'yuzde';
            if (n > 0) {
              const sayi = String(n).replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '');
              badge = tip === 'tutar' ? (sayi + '₺ indirim') : ('%' + sayi + ' indirim');
            }
          }
          badge = badge || 'İndirim';
          const title = (baslik && baslik.value.trim()) || 'Kampanya başlığı';
          const desc = (aciklama && aciklama.value.trim()) || fallback;
          if (badgeEl) badgeEl.textContent = badge;
          if (chipEl) chipEl.textContent = badge;
          if (titleEl) titleEl.textContent = title;
          if (descEl) descEl.textContent = desc;
        };

        colorInput.addEventListener('input', function () { paint(colorInput.value); });
        hexInput.addEventListener('input', function () {
          let value = hexInput.value.trim();
          if (value && value.charAt(0) !== '#') value = '#' + value;
          if (/^#[0-9a-fA-F]{6}$/.test(value)) paint(value);
        });
        hexInput.addEventListener('blur', function () {
          let value = hexInput.value.trim();
          if (value && value.charAt(0) !== '#') value = '#' + value;
          if (/^#[0-9a-fA-F]{6}$/.test(value)) paint(value);
          else hexInput.value = colorInput.value.toUpperCase();
        });
        presets.forEach(function (btn) {
          btn.addEventListener('click', function () { paint(btn.getAttribute('data-hex') || ''); });
        });
        [baslik, aciklama, badgeField, indirimTip, indirimDeger].forEach(function (el) {
          if (el) el.addEventListener('input', syncText);
        });
        paint(colorInput.value);
        syncText();
      });
    })();
    </script>

<?php elseif ($tab === 'indirim'): ?>
    <?php
    $eskiFiyatlar = array_values(array_filter(
        $urunList,
        static fn (array $u): bool => $u['kampanya_fiyat'] !== null && $u['kampanya_fiyat'] !== ''
    ));
    ?>
    <div class="panel" style="margin-bottom:1rem">
        <div class="section-title-row">
            <h2>Yeni ürün indirimi</h2>
            <button type="button" class="help-pop" data-help="help-indirim" aria-label="Ürün indirimi ne işe yarar?">
                <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M12 11v6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><circle cx="12" cy="7.5" r="1" fill="currentColor"/></svg>
            </button>
        </div>
        <p class="muted" style="margin-top:0">Menü fiyatını düşürür. Birden fazla indirim tanımlanabilir; kayıtlar altta listelenir.</p>
        <form method="post" class="form-grid form-grid--2">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="indirim_ekle">
            <input type="hidden" name="tab" value="indirim">
            <div class="form-group form-group--full">
                <label>Başlık</label>
                <input class="crm-input" type="text" name="baslik" required maxlength="120" placeholder="Örn: İçeceklerde %20">
            </div>
            <div class="form-group">
                <label>Tip</label>
                <select class="crm-input" name="tip">
                    <option value="yuzde">Yüzde (%)</option>
                    <option value="tutar">Tutar (₺)</option>
                </select>
            </div>
            <div class="form-group">
                <label>Değer</label>
                <input class="crm-input" type="number" name="deger" step="0.01" min="0.01" required placeholder="20">
            </div>
            <?php kampanya_tarih_kutusu(null, null); ?>
            <?php kampanya_urun_kutusu($urunGruplari, 'hepsi', []); ?>
            <div class="kampanya-studio__actions">
                <button class="btn btn-primary" type="submit">Ekle</button>
            </div>
        </form>
    </div>

    <div class="section-title-row section-title-row--list">
        <h2>Kayıtlı indirimler</h2>
        <button type="button" class="help-pop" data-help="help-indirim-liste" aria-label="İndirim listesi ne işe yarar?">
            <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M12 11v6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><circle cx="12" cy="7.5" r="1" fill="currentColor"/></svg>
        </button>
        <span class="kampanya-count"><?= count($indirimList) ?></span>
    </div>
    <p class="muted kampanya-list-lead">Ürüne özel indirim varsa, tüm ürünlere tanımlı indirim o ürüne uygulanmaz.</p>

    <?php if (!$indirimList): ?>
        <div class="crm-empty"><strong>İndirim kampanyası yok</strong><p class="muted">Yukarıdan ilk indirimini ekle.</p></div>
    <?php else: ?>
        <div class="kampanya-list">
            <?php foreach ($indirimList as $ind): ?>
                <?php
                $bas = (string) ($ind['baslangic'] ?? '');
                $bit = (string) ($ind['bitis'] ?? '');
                $kapsam = (string) ($ind['kapsam'] ?? 'hepsi') === 'secili' ? 'secili' : 'hepsi';
                $seciliUrunler = $indirimUrunMap[(int) $ind['id']] ?? [];
                $gecerli = (int) $ind['aktif'] === 1 && kampanya_simdi_gecerli($bas !== '' ? $bas : null, $bit !== '' ? $bit : null);
                $degerMetin = (string) $ind['tip'] === 'tutar'
                    ? money((float) $ind['deger']) . ' indirim'
                    : '%' . rtrim(rtrim(number_format((float) $ind['deger'], 2, '.', ''), '0'), '.');
                ?>
                <details class="kampanya-kayit">
                    <summary class="kampanya-kayit-head">
                        <strong><?= e((string) $ind['baslik']) ?></strong>
                        <span><?= e($degerMetin) ?></span>
                        <span><?= e(kampanya_tarih_metni($bas !== '' ? $bas : null, $bit !== '' ? $bit : null)) ?></span>
                        <span><?= $kapsam === 'secili' ? count($seciliUrunler) . ' ürün' : 'Tüm ürünler' ?></span>
                        <span class="<?= $gecerli ? 'is-live' : 'is-off' ?>"><?= $gecerli ? 'Uygulanıyor' : 'Uygulanmıyor' ?></span>
                    </summary>
                    <form method="post" class="form-grid form-grid--2 kampanya-kayit__form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="indirim_guncelle">
                        <input type="hidden" name="tab" value="indirim">
                        <input type="hidden" name="id" value="<?= (int) $ind['id'] ?>">
                        <div class="form-group form-group--full">
                            <label>Başlık</label>
                            <input class="crm-input" type="text" name="baslik" value="<?= e((string) $ind['baslik']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Tip</label>
                            <select class="crm-input" name="tip">
                                <option value="yuzde" <?= (string) $ind['tip'] === 'yuzde' ? 'selected' : '' ?>>Yüzde (%)</option>
                                <option value="tutar" <?= (string) $ind['tip'] === 'tutar' ? 'selected' : '' ?>>Tutar (₺)</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Değer</label>
                            <input class="crm-input" type="number" name="deger" step="0.01" min="0.01" value="<?= e((string) $ind['deger']) ?>" required>
                        </div>
                        <?php kampanya_tarih_kutusu($bas !== '' ? $bas : null, $bit !== '' ? $bit : null); ?>
                        <?php kampanya_urun_kutusu($urunGruplari, $kapsam, $seciliUrunler); ?>
                        <div class="kampanya-studio__actions">
                            <label class="kampanya-toggle">
                                <input type="checkbox" name="aktif" value="1" <?= (int) $ind['aktif'] === 1 ? 'checked' : '' ?>>
                                <span>Aktif</span>
                            </label>
                            <button class="btn btn-primary btn-sm" type="submit">Kaydet</button>
                            <button class="btn btn-ghost btn-sm" type="submit" form="silIndirim-<?= (int) $ind['id'] ?>" data-confirm="İndirim silinsin mi?">Sil</button>
                        </div>
                    </form>
                    <form method="post" id="silIndirim-<?= (int) $ind['id'] ?>" hidden>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="indirim_sil">
                        <input type="hidden" name="tab" value="indirim">
                        <input type="hidden" name="id" value="<?= (int) $ind['id'] ?>">
                    </form>
                </details>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($eskiFiyatlar): ?>
        <div class="panel" style="margin-top:1rem">
            <h2 style="margin-top:0;font-size:1.05rem">Doğrudan ürün fiyatı</h2>
            <p class="muted" style="margin-top:0">Bunlar ürüne özel eski fiyatlar. Tüm ürünlere tanımlı indirim bu ürünlere uygulanmaz. Kaldırmak için alanı boşaltıp kaydet.</p>
            <div class="crm-table-wrap">
                <table class="crm-table">
                    <thead>
                    <tr>
                        <th>Ürün</th>
                        <th>Normal</th>
                        <th>Kampanya fiyatı</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($eskiFiyatlar as $u): ?>
                        <tr>
                            <td><strong><?= e((string) $u['ad']) ?></strong></td>
                            <td><?= e(money((float) $u['fiyat'])) ?></td>
                            <td colspan="2">
                                <form method="post" class="crm-inline-discount">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="indirim_kaydet">
                                    <input type="hidden" name="tab" value="indirim">
                                    <input type="hidden" name="urun_id" value="<?= (int) $u['id'] ?>">
                                    <input class="crm-input" type="number" name="kampanya_fiyat" step="0.01" min="0" value="<?= e((string) $u['kampanya_fiyat']) ?>" style="max-width:8rem">
                                    <button class="btn btn-primary btn-sm" type="submit">Kaydet</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

<?php else: ?>
    <div class="panel" style="margin-bottom:1rem">
        <h2 style="margin-top:0;font-size:1.05rem">Yeni kupon</h2>
        <p class="muted" style="margin-top:0">Müşteri sepette bu kodu girerek indirim alır (yalnızca senin işletmende).</p>
        <form method="post" class="form-grid form-grid--3">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="kupon_ekle">
            <input type="hidden" name="tab" value="kupon">
            <div class="form-group">
                <label>Kod</label>
                <input class="crm-input" type="text" name="kod" required maxlength="24" placeholder="ORNEK20" style="text-transform:uppercase">
            </div>
            <div class="form-group">
                <label>Etiket</label>
                <input class="crm-input" type="text" name="etiket" maxlength="80" placeholder="İçeceklerde %20">
            </div>
            <div class="form-group">
                <label>Tip</label>
                <select class="crm-input" name="tip">
                    <option value="yuzde">Yüzde (%)</option>
                    <option value="tutar">Tutar (₺)</option>
                </select>
            </div>
            <div class="form-group">
                <label>Değer</label>
                <input class="crm-input" type="number" name="deger" step="0.01" min="0.01" required placeholder="20">
            </div>
            <div class="form-group">
                <label>Min. sepet (₺)</label>
                <input class="crm-input" type="number" name="min_sepet" step="0.01" min="0" value="0">
            </div>
            <div class="form-group">
                <label>Kullanım limiti</label>
                <input class="crm-input" type="number" name="kullanim_limiti" min="1" placeholder="Sınırsız">
            </div>
            <div class="form-group">
                <label>Son kullanma</label>
                <input class="crm-input" type="date" name="expires_at" required value="<?= e(date('Y-m-d', strtotime('+30 days'))) ?>">
            </div>
            <div class="form-group" style="display:flex;align-items:flex-end">
                <button class="btn btn-primary" type="submit">Kupon oluştur</button>
            </div>
        </form>
    </div>

    <div class="section-title-row section-title-row--list">
        <h2>Kayıtlı kuponlar</h2>
        <span class="kampanya-count"><?= count($kuponList) ?></span>
    </div>
    <?php if (!$kuponList): ?>
        <div class="crm-empty"><strong>Kupon yok</strong><p class="muted">İlk kuponunu yukarıdan tanımla.</p></div>
    <?php else: ?>
        <div class="kampanya-list">
            <?php foreach ($kuponList as $kp): ?>
                <details class="kampanya-kayit">
                    <summary class="kampanya-kayit-head">
                        <strong><?= e((string) $kp['kod']) ?></strong>
                        <span><?= e((string) $kp['etiket']) ?></span>
                        <span><?= (string) $kp['tip'] === 'tutar' ? e(money((float) $kp['deger'])) : '%' . e(rtrim(rtrim(number_format((float) $kp['deger'], 2, '.', ''), '0'), '.')) ?></span>
                        <span class="<?= (int) $kp['aktif'] === 1 ? 'is-live' : 'is-off' ?>"><?= (int) $kp['aktif'] === 1 ? 'Aktif' : 'Pasif' ?></span>
                    </summary>
                    <form method="post" class="form-grid form-grid--2 kampanya-kayit__form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="kupon_guncelle">
                        <input type="hidden" name="tab" value="kupon">
                        <input type="hidden" name="id" value="<?= (int) $kp['id'] ?>">
                        <div class="form-group form-group--full">
                            <p class="muted" style="margin:0;font-size:0.8rem">
                                Kullanım: <?= (int) $kp['kullanim_sayisi'] ?>
                                <?php if ($kp['kullanim_limiti'] !== null): ?>
                                    / <?= (int) $kp['kullanim_limiti'] ?>
                                <?php else: ?>
                                    · sınırsız
                                <?php endif; ?>
                            </p>
                        </div>
                        <div class="form-group">
                            <label>Etiket</label>
                            <input class="crm-input" type="text" name="etiket" value="<?= e((string) $kp['etiket']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Tip</label>
                            <select class="crm-input" name="tip">
                                <option value="yuzde" <?= (string) $kp['tip'] === 'yuzde' ? 'selected' : '' ?>>Yüzde</option>
                                <option value="tutar" <?= (string) $kp['tip'] === 'tutar' ? 'selected' : '' ?>>Tutar</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Değer</label>
                            <input class="crm-input" type="number" name="deger" step="0.01" value="<?= e((string) $kp['deger']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Min. sepet</label>
                            <input class="crm-input" type="number" name="min_sepet" step="0.01" value="<?= e((string) $kp['min_sepet']) ?>">
                        </div>
                        <div class="form-group">
                            <label>Limit</label>
                            <input class="crm-input" type="number" name="kullanim_limiti" min="1" value="<?= $kp['kullanim_limiti'] !== null ? (int) $kp['kullanim_limiti'] : '' ?>" placeholder="Sınırsız">
                        </div>
                        <div class="form-group">
                            <label>Son kullanma</label>
                            <input class="crm-input" type="date" name="expires_at" value="<?= e(date('Y-m-d', strtotime((string) $kp['expires_at']))) ?>" required>
                        </div>
                        <div class="form-group">
                            <label class="check-inline"><input type="checkbox" name="aktif" value="1" <?= (int) $kp['aktif'] === 1 ? 'checked' : '' ?>> Aktif</label>
                        </div>
                        <div class="form-group" style="display:flex;gap:0.45rem;flex-wrap:wrap;align-items:flex-end">
                            <button class="btn btn-primary btn-sm" type="submit">Kaydet</button>
                            <button class="btn btn-ghost btn-sm" type="submit" form="silKupon-<?= (int) $kp['id'] ?>" data-confirm="Kupon silinsin mi?">Sil</button>
                        </div>
                    </form>
                    <form method="post" id="silKupon-<?= (int) $kp['id'] ?>" hidden>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="kupon_sil">
                        <input type="hidden" name="tab" value="kupon">
                        <input type="hidden" name="id" value="<?= (int) $kp['id'] ?>">
                    </form>
                </details>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<div class="help-layer" id="help-vitrin" hidden>
    <div class="help-layer__card" role="dialog" aria-modal="true" aria-labelledby="help-vitrin-title">
        <button type="button" class="help-layer__close" data-help-close aria-label="Kapat">×</button>
        <h3 id="help-vitrin-title">Vitrin kampanyası</h3>
        <p>Ana sayfadaki renkli karttır. Yüzde ya da tutar indirimi, seçtiğin ürünlere veya tüm menüye uygulanır. Ürünün özel indirimi varsa, tüm ürünler indirimi o ürüne eklenmez.</p>
        <p>Müşteri karta girince kampanyalı ürünleri görür. Sepete eklerken ve ödemede fiyat, indirim düşülmüş haliyle görünür.</p>
        <p>Tarih dışındaki veya pasif kampanyalar fiyata yansımaz.</p>
    </div>
</div>
<div class="help-layer" id="help-vitrin-liste" hidden>
    <div class="help-layer__card" role="dialog" aria-modal="true" aria-labelledby="help-vitrin-liste-title">
        <button type="button" class="help-layer__close" data-help-close aria-label="Kapat">×</button>
        <h3 id="help-vitrin-liste-title">Kayıtlı vitrin kampanyaları</h3>
        <p>Yukarıdan eklediğin kartlar burada listelenir. Birden fazla kampanya aynı anda durabilir; her birini ayrı kaydedebilir veya silebilirsin.</p>
        <p>Pasif olanlar ve tarihi gelmemiş ya da bitmiş olanlar müşteri vitrininde görünmez.</p>
    </div>
</div>
<div class="help-layer" id="help-indirim" hidden>
    <div class="help-layer__card" role="dialog" aria-modal="true" aria-labelledby="help-indirim-title">
        <button type="button" class="help-layer__close" data-help-close aria-label="Kapat">×</button>
        <h3 id="help-indirim-title">Ürün indirimi</h3>
        <p>Menüde üstü çizili eski fiyatın yanında görünen indirimli satış tutarını belirler. Sepete de bu tutar eklenir.</p>
        <p>Yüzde ya da sabit tutar girebilirsin. Tüm ürünlerde veya işaretlediğin ürünlerde geçerli olur. Başlangıç, süre ve bitiş ile ne zaman çalışacağını seçersin.</p>
    </div>
</div>
<div class="help-layer" id="help-indirim-liste" hidden>
    <div class="help-layer__card" role="dialog" aria-modal="true" aria-labelledby="help-indirim-liste-title">
        <button type="button" class="help-layer__close" data-help-close aria-label="Kapat">×</button>
        <h3 id="help-indirim-liste-title">Kayıtlı indirimler</h3>
        <p>Tanımladığın indirim kampanyaları burada listelenir. Her birinin kendi tarihi ve ürün kapsamı vardır; birden fazlası aynı anda açık olabilir.</p>
        <p>Bir ürün hem özel indirimde hem tüm ürünler indirimindeyse yalnızca özel indirim geçerlidir. Süresi dolan veya pasif olanlar fiyata yansımaz.</p>
    </div>
</div>
<script>
(function () {
  document.querySelectorAll('[data-help]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const layer = document.getElementById(btn.getAttribute('data-help') || '');
      if (layer) layer.hidden = false;
    });
  });
  document.querySelectorAll('[data-kampanya-edit]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const kayit = btn.closest('.kampanya-kayit');
      const panel = kayit ? kayit.querySelector('[data-kampanya-panel]') : null;
      if (!panel) return;
      const acik = panel.hidden;
      panel.hidden = !acik;
      btn.setAttribute('aria-expanded', acik ? 'true' : 'false');
      btn.textContent = acik ? 'Kapat' : 'Düzenle';
    });
  });
  document.querySelectorAll('.help-layer').forEach(function (layer) {
    layer.addEventListener('click', function (event) {
      if (event.target === layer) layer.hidden = true;
    });
    layer.querySelectorAll('[data-help-close]').forEach(function (btn) {
      btn.addEventListener('click', function () { layer.hidden = true; });
    });
  });
  document.addEventListener('keydown', function (event) {
    if (event.key !== 'Escape') return;
    document.querySelectorAll('.help-layer').forEach(function (layer) { layer.hidden = true; });
  });

  document.querySelectorAll('[data-kampanya-tarih]').forEach(function (box) {
    const bas = box.querySelector('[data-tarih-bas]');
    const sure = box.querySelector('[data-tarih-sure]');
    const bit = box.querySelector('[data-tarih-bit]');
    if (!bas || !sure || !bit) return;
    const iso = function (date) {
      const m = String(date.getMonth() + 1).padStart(2, '0');
      const d = String(date.getDate()).padStart(2, '0');
      return date.getFullYear() + '-' + m + '-' + d;
    };
    const syncFromSure = function () {
      const days = parseInt(sure.value, 10);
      if (!bas.value || !days || days < 1) return;
      const start = new Date(bas.value + 'T00:00:00');
      if (Number.isNaN(start.getTime())) return;
      start.setDate(start.getDate() + days - 1);
      bit.value = iso(start);
    };
    const syncFromBit = function () {
      if (!bas.value || !bit.value) return;
      const a = new Date(bas.value + 'T00:00:00');
      const b = new Date(bit.value + 'T00:00:00');
      if (Number.isNaN(a.getTime()) || Number.isNaN(b.getTime())) return;
      const days = Math.round((b - a) / 86400000) + 1;
      if (days > 0) sure.value = String(days);
    };
    sure.addEventListener('input', syncFromSure);
    bas.addEventListener('change', function () { if (sure.value) syncFromSure(); });
    bit.addEventListener('change', syncFromBit);
  });

  document.querySelectorAll('[data-kapsam-kutu]').forEach(function (box) {
    const list = box.querySelector('[data-urun-liste]');
    const sync = function () {
      const selected = box.querySelector('input[name="kapsam"]:checked');
      if (list) list.hidden = !(selected && selected.value === 'secili');
    };
    box.querySelectorAll('input[name="kapsam"]').forEach(function (radio) {
      radio.addEventListener('change', sync);
    });
    sync();
  });
})();
</script>

<?php require __DIR__ . '/../../includes/isletme_footer.php'; ?>

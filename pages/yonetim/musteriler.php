<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('yonetici');

ensure_musteri_hesap_durum($pdo);

$filtreQ = trim((string) ($_GET['q'] ?? ''));
$filtreIl = trim((string) ($_GET['il'] ?? ''));
$filtreIlce = trim((string) ($_GET['ilce'] ?? ''));

$iller = location_iller();
if ($filtreIl !== '' && !in_array($filtreIl, $iller, true)) {
    $filtreIl = '';
    $filtreIlce = '';
}
$ilceler = $filtreIl !== '' ? location_ilceler($filtreIl) : [];
if ($filtreIlce !== '' && !in_array($filtreIlce, $ilceler, true)) {
    $filtreIlce = '';
}

$filterQs = static function () use ($filtreQ, $filtreIl, $filtreIlce): string {
    $params = [];
    if ($filtreQ !== '') {
        $params['q'] = $filtreQ;
    }
    if ($filtreIl !== '') {
        $params['il'] = $filtreIl;
    }
    if ($filtreIlce !== '') {
        $params['ilce'] = $filtreIlce;
    }
    return $params === [] ? '' : ('?' . http_build_query($params));
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $back = '/pages/yonetim/musteriler.php' . $filterQs();

    if ($id < 1 || (string) ($_POST['action'] ?? '') !== 'hesap_durum') {
        flash('error', 'Geçersiz işlem.');
        redirect($back);
    }

    $durum = (string) ($_POST['hesap_durum'] ?? '') === 'aktif' ? 'aktif' : 'askida';
    $upd = $pdo->prepare(
        "UPDATE kullanicilar SET hesap_durum = ? WHERE id = ? AND rol = 'musteri'"
    );
    $upd->execute([$durum, $id]);
    if ($upd->rowCount() < 1) {
        flash('error', 'Müşteri bulunamadı.');
    } else {
        flash('success', $durum === 'aktif' ? 'Hesap yeniden aktif.' : 'Hesap askıya alındı. Giriş yapamaz.');
    }
    redirect($back);
}

$sql = "SELECT k.id, k.ad, k.email, k.telefon, k.adres, k.il, k.ilce, k.mahalle,
               k.email_dogrulandi, k.telefon_dogrulandi, k.hesap_durum, k.created_at,
               (SELECT COUNT(*) FROM siparisler s WHERE s.musteri_id = k.id) AS siparis_sayisi
        FROM kullanicilar k
        WHERE k.rol = 'musteri'";
$params = [];

if ($filtreQ !== '') {
    $sql .= ' AND k.ad LIKE ?';
    $params[] = '%' . $filtreQ . '%';
}
if ($filtreIl !== '') {
    $sql .= ' AND k.il = ?';
    $params[] = $filtreIl;
}
if ($filtreIlce !== '') {
    $sql .= ' AND k.ilce = ?';
    $params[] = $filtreIlce;
}

$sql .= ' ORDER BY k.id DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$adresler = [];
$kartlar = [];
$sonSiparisler = [];
if ($rows !== []) {
    $ids = array_map(static fn (array $row): int => (int) $row['id'], $rows);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    $adresStmt = $pdo->prepare(
        "SELECT * FROM musteri_adresler WHERE musteri_id IN ($placeholders) ORDER BY varsayilan DESC, id ASC"
    );
    $adresStmt->execute($ids);
    foreach ($adresStmt->fetchAll() as $adres) {
        $adresler[(int) $adres['musteri_id']][] = $adres;
    }

    $kartStmt = $pdo->prepare(
        "SELECT musteri_id, takma_ad, kart_sahibi, son4, marka, son_kullanma_ay, son_kullanma_yil
         FROM musteri_kartlar WHERE musteri_id IN ($placeholders) ORDER BY id DESC"
    );
    $kartStmt->execute($ids);
    foreach ($kartStmt->fetchAll() as $kart) {
        $kartlar[(int) $kart['musteri_id']][] = $kart;
    }

    $sipStmt = $pdo->prepare(
        "SELECT s.id, s.musteri_id, s.toplam, s.durum, s.created_at, i.isletme_adi
         FROM siparisler s
         JOIN isletmeler i ON i.id = s.isletme_id
         WHERE s.musteri_id IN ($placeholders)
         ORDER BY s.id DESC"
    );
    $sipStmt->execute($ids);
    foreach ($sipStmt->fetchAll() as $sip) {
        $mid = (int) $sip['musteri_id'];
        if (count($sonSiparisler[$mid] ?? []) >= 5) {
            continue;
        }
        $sonSiparisler[$mid][] = $sip;
    }
}

$yaz = static function (mixed $value): string {
    $text = trim((string) $value);
    return $text === '' ? '—' : $text;
};

$filtreAktif = $filtreQ !== '' || $filtreIl !== '' || $filtreIlce !== '';

$pageTitle = 'Müşteriler';
$yonetimNav = 'musteriler';
require __DIR__ . '/../../includes/yonetim_header.php';
?>

<p class="crm-lead">
    İsim, il ve ilçe ile listele. Askıya alınan müşteri giriş yapamaz; tekrar aktif edince hesabı açılır.
</p>

<form method="get" class="yonetim-isletme-filter" id="yonetimMusteriFilter" data-lokasyon-api="<?= e(url('/api/lokasyon.php')) ?>">
    <div class="form-group">
        <label for="filtre_q">İsim</label>
        <input
            class="crm-input"
            type="search"
            id="filtre_q"
            name="q"
            value="<?= e($filtreQ) ?>"
            placeholder="Müşteri adı"
        >
    </div>
    <div class="form-group">
        <label for="filtre_il">İl</label>
        <select class="crm-input" id="filtre_il" name="il">
            <option value="">Tümü</option>
            <?php foreach ($iller as $il): ?>
                <option value="<?= e($il) ?>" <?= $filtreIl === $il ? 'selected' : '' ?>><?= e($il) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label for="filtre_ilce">İlçe</label>
        <select class="crm-input" id="filtre_ilce" name="ilce" <?= $filtreIl === '' ? 'disabled' : '' ?>>
            <option value="">Tümü</option>
            <?php foreach ($ilceler as $ilce): ?>
                <option value="<?= e($ilce) ?>" <?= $filtreIlce === $ilce ? 'selected' : '' ?>><?= e($ilce) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="yonetim-isletme-filter__actions">
        <button class="btn btn-primary btn-sm" type="submit">Filtrele</button>
        <?php if ($filtreAktif): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('/pages/yonetim/musteriler.php')) ?>">Temizle</a>
        <?php endif; ?>
    </div>
</form>

<p class="muted yonetim-isletme-filter__count">
    <?= count($rows) ?> müşteri
    <?php if ($filtreAktif): ?>gösteriliyor<?php else: ?>toplam<?php endif; ?>
</p>

<?php if (!$rows): ?>
    <div class="crm-empty">
        <strong>Sonuç yok</strong>
        <p class="muted">Bu filtreye uyan müşteri bulunamadı.</p>
        <?php if ($filtreAktif): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('/pages/yonetim/musteriler.php')) ?>">Filtreyi temizle</a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="panel">
        <div class="table-wrap yonetim-musteri-wrap">
            <table class="yonetim-musteri-table">
                <colgroup>
                    <col class="is-id">
                    <col class="is-ad">
                    <col class="is-mail">
                    <col class="is-tel">
                    <col class="is-konum">
                    <col class="is-sayi">
                    <col class="is-tarih">
                    <col class="is-hesap">
                    <col class="is-detay">
                </colgroup>
                <thead>
                <tr>
                    <th>#</th>
                    <th>Ad</th>
                    <th>E-posta</th>
                    <th>Telefon</th>
                    <th>Konum</th>
                    <th>Sipariş</th>
                    <th>Kayıt</th>
                    <th>Hesap</th>
                    <th></th>
                </tr>
                </thead>
                <?php foreach ($rows as $row): ?>
                    <?php
                    $mid = (int) $row['id'];
                    $askida = (string) ($row['hesap_durum'] ?? 'aktif') === 'askida';
                    $musteriAdresleri = $adresler[$mid] ?? [];
                    $musteriKartlari = $kartlar[$mid] ?? [];
                    $musteriSiparisleri = $sonSiparisler[$mid] ?? [];
                    ?>
                    <tbody data-musteri-card>
                    <tr class="yonetim-musteri-row<?= $askida ? ' is-askida' : '' ?>">
                        <td><?= $mid ?></td>
                        <td><?= e((string) $row['ad']) ?></td>
                        <td><?= e((string) $row['email']) ?></td>
                        <td><?= e($yaz($row['telefon'] ?? '')) ?></td>
                        <td><?= e(trim(($row['il'] ?? '') . ' / ' . ($row['ilce'] ?? ''), ' /') ?: '—') ?></td>
                        <td><?= (int) $row['siparis_sayisi'] ?></td>
                        <td><?= e(date('d.m.Y', strtotime((string) $row['created_at']))) ?></td>
                        <td>
                            <form method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="hesap_durum">
                                <input type="hidden" name="id" value="<?= $mid ?>">
                                <input type="hidden" name="hesap_durum" value="askida">
                                <label class="kampanya-toggle kampanya-toggle--inline">
                                    <input type="checkbox" name="hesap_durum" value="aktif" <?= $askida ? '' : 'checked' ?> onchange="this.form.submit()">
                                    <span><em class="is-on">Aktif</em><em class="is-off">Askıda</em></span>
                                </label>
                            </form>
                        </td>
                        <td>
                            <button type="button" class="btn btn-ghost btn-sm" data-musteri-toggle aria-expanded="false">Detay</button>
                        </td>
                    </tr>
                    <tr class="yonetim-musteri-detail-row" data-musteri-panel hidden>
                        <td colspan="9">
                            <div class="yonetim-musteri-detail">
                                <section>
                                    <h3>Hesap</h3>
                                    <dl>
                                        <dt>Ad</dt><dd><?= e($yaz($row['ad'] ?? '')) ?></dd>
                                        <dt>E-posta</dt><dd><?php if (trim((string) ($row['email'] ?? '')) !== ''): ?><a href="mailto:<?= e((string) $row['email']) ?>"><?= e((string) $row['email']) ?></a><?php else: ?>—<?php endif; ?></dd>
                                        <dt>Telefon</dt><dd><?php if (trim((string) ($row['telefon'] ?? '')) !== ''): ?><a href="tel:<?= e((string) $row['telefon']) ?>"><?= e((string) $row['telefon']) ?></a><?php else: ?>—<?php endif; ?></dd>
                                        <dt>E-posta doğrulama</dt><dd><?= (int) ($row['email_dogrulandi'] ?? 0) === 1 ? 'Doğrulandı' : 'Doğrulanmadı' ?></dd>
                                        <dt>Telefon doğrulama</dt><dd><?= (int) ($row['telefon_dogrulandi'] ?? 0) === 1 ? 'Doğrulandı' : 'Doğrulanmadı' ?></dd>
                                        <dt>Hesap</dt><dd><?= $askida ? 'Askıda' : 'Aktif' ?></dd>
                                        <dt>Kayıt</dt><dd><?= e(date('d.m.Y H:i', strtotime((string) $row['created_at']))) ?></dd>
                                        <dt>Sipariş</dt><dd><?= (int) $row['siparis_sayisi'] ?></dd>
                                    </dl>
                                </section>
                                <section>
                                    <h3>Kayıtlı konum</h3>
                                    <dl>
                                        <dt>İl</dt><dd><?= e($yaz($row['il'] ?? '')) ?></dd>
                                        <dt>İlçe</dt><dd><?= e($yaz($row['ilce'] ?? '')) ?></dd>
                                        <dt>Mahalle</dt><dd><?= e($yaz($row['mahalle'] ?? '')) ?></dd>
                                        <dt>Adres</dt><dd><?= e($yaz($row['adres'] ?? '')) ?></dd>
                                    </dl>
                                </section>
                                <section>
                                    <h3>Adresler</h3>
                                    <?php if (!$musteriAdresleri): ?>
                                        <p>Kayıtlı adres yok.</p>
                                    <?php else: ?>
                                        <ul>
                                            <?php foreach ($musteriAdresleri as $adres): ?>
                                                <li>
                                                    <strong><?= e((string) $adres['takma_ad']) ?></strong>
                                                    <?= (int) $adres['varsayilan'] === 1 ? ' · varsayılan' : '' ?>
                                                    <span><?= e(trim((string) $adres['adres_detay'] . ', ' . (string) $adres['mahalle'] . ', ' . (string) $adres['ilce'] . ', ' . (string) $adres['il'], ', ')) ?></span>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                </section>
                                <section>
                                    <h3>Kartlar</h3>
                                    <?php if (!$musteriKartlari): ?>
                                        <p>Kayıtlı kart yok.</p>
                                    <?php else: ?>
                                        <ul>
                                            <?php foreach ($musteriKartlari as $kart): ?>
                                                <li>
                                                    <strong><?= e((string) $kart['takma_ad']) ?></strong>
                                                    <span><?= e(card_brand_label((string) $kart['marka'])) ?> ···· <?= e((string) $kart['son4']) ?> · <?= e((string) $kart['kart_sahibi']) ?> · <?= sprintf('%02d/%d', (int) $kart['son_kullanma_ay'], (int) $kart['son_kullanma_yil']) ?></span>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                </section>
                                <section class="is-wide">
                                    <h3>Son siparişler</h3>
                                    <?php if (!$musteriSiparisleri): ?>
                                        <p>Sipariş yok.</p>
                                    <?php else: ?>
                                        <ul>
                                            <?php foreach ($musteriSiparisleri as $sip): ?>
                                                <li>
                                                    <strong>#<?= (int) $sip['id'] ?></strong>
                                                    <span><?= e((string) $sip['isletme_adi']) ?> · <?= e(money((float) $sip['toplam'])) ?> · <?= e(durum_label((string) $sip['durum'])) ?> · <?= e(date('d.m.Y H:i', strtotime((string) $sip['created_at']))) ?></span>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                </section>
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
  document.querySelectorAll('[data-musteri-card]').forEach(function (card) {
    var btn = card.querySelector('[data-musteri-toggle]');
    var panel = card.querySelector('[data-musteri-panel]');
    var row = card.querySelector('.yonetim-musteri-row');
    if (!btn || !panel) return;
    btn.addEventListener('click', function () {
      var open = panel.hidden;
      panel.hidden = !open;
      btn.textContent = open ? 'Kapat' : 'Detay';
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (row) row.classList.toggle('is-open', open);
    });
  });

  var form = document.getElementById('yonetimMusteriFilter');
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

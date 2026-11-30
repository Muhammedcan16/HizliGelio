<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/locations.php';
require_login('yonetici');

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
    $action = (string) ($_POST['action'] ?? 'durum');
    $id = (int) ($_POST['id'] ?? 0);
    $back = '/pages/yonetim/isletmeler.php' . $filterQs();

    if ($id < 1) {
        flash('error', 'Geçersiz işletme.');
        redirect($back);
    }

    if ($action === 'durum') {
        $durum = (string) ($_POST['durum'] ?? '');
        if (in_array($durum, ['beklemede', 'aktif', 'pasif'], true)) {
            $pdo->prepare('UPDATE isletmeler SET durum = ? WHERE id = ?')->execute([$durum, $id]);
            flash('success', 'İşletme durumu güncellendi.');
        } else {
            flash('error', 'Geçersiz durum.');
        }
        redirect($back);
    }

    if ($action === 'oranlar') {
        $komisyonYuzde = (float) str_replace(',', '.', (string) ($_POST['komisyon_yuzde'] ?? '10'));
        $odemeYuzde = (float) str_replace(',', '.', (string) ($_POST['odeme_yuzde'] ?? '2.5'));
        $kurye = (float) str_replace(',', '.', (string) ($_POST['kurye_ucreti'] ?? '29.90'));

        if ($komisyonYuzde < 0 || $komisyonYuzde > 100 || $odemeYuzde < 0 || $odemeYuzde > 100 || $kurye < 0) {
            flash('error', 'Oranlar 0–100 arasında, kurye ücreti 0 veya üzeri olmalı.');
            redirect($back);
        }

        $pdo->prepare(
            'UPDATE isletmeler
             SET komisyon_orani = ?, odeme_kesinti_orani = ?, kurye_ucreti = ?
             WHERE id = ?'
        )->execute([
            round($komisyonYuzde / 100, 4),
            round($odemeYuzde / 100, 4),
            round($kurye, 2),
            $id,
        ]);
        flash('success', 'Muhasebe oranları güncellendi.');
        redirect($back);
    }

    if ($action === 'kuryego_bagla') {
        $bagla = kuryego_isletme_otomatik_bagla($pdo, $id);
        if ($bagla['ok']) {
            flash('success', 'KuryeGO hesabı açıldı ve bağlandı.');
        } else {
            flash('error', 'KuryeGO bağlanamadı: ' . ($bagla['error'] ?? ''));
        }
        redirect($back);
    }

    if ($action === 'kuryego_kullanim') {
        kuryego_ensure_schema($pdo);
        $acik = (string) ($_POST['kullanim'] ?? '0') === '1' ? 1 : 0;
        $upd = $pdo->prepare(
            'UPDATE isletmeler SET kuryego_kullanim = ? WHERE id = ? AND kuryego_entity_id IS NOT NULL'
        );
        $upd->execute([$acik, $id]);
        if ($upd->rowCount() < 1) {
            flash('error', 'KuryeGO hesabı bağlı değilken kullanım değiştirilemez.');
        } else {
            flash('success', $acik === 1 ? 'KuryeGO kullanımı açıldı.' : 'KuryeGO kullanımı kapatıldı. Hesap duruyor.');
        }
        redirect($back);
    }

    flash('error', 'Geçersiz işlem.');
    redirect($back);
}

$sql = "SELECT i.*, k.email, k.telefon, k.ad AS hesap_ad
        FROM isletmeler i
        JOIN kullanicilar k ON k.id = i.kullanici_id
        WHERE 1=1";
$params = [];

kuryego_ensure_schema($pdo);

if ($filtreQ !== '') {
    $sql .= ' AND (
        i.isletme_adi LIKE ?
        OR i.yetkili_ad LIKE ?
        OR k.email LIKE ?
        OR k.telefon LIKE ?
        OR k.ad LIKE ?
    )';
    $like = '%' . $filtreQ . '%';
    $params = array_merge($params, [$like, $like, $like, $like, $like]);
}
if ($filtreIl !== '') {
    $sql .= ' AND i.il = ?';
    $params[] = $filtreIl;
}
if ($filtreIlce !== '') {
    $sql .= ' AND i.ilce = ?';
    $params[] = $filtreIlce;
}

$sql .= " ORDER BY FIELD(i.durum, 'beklemede', 'aktif', 'pasif'), i.isletme_adi ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$filtreAktif = $filtreQ !== '' || $filtreIl !== '' || $filtreIlce !== '';

$pageTitle = 'İşletmeler';
$yonetimNav = 'isletmeler';
require __DIR__ . '/../../includes/yonetim_header.php';
?>

<p class="crm-lead">
    Onay, durum ve muhasebe oranları (kurye, ödeme kesintisi, komisyon).
    İl, ilçe ve isim ile birlikte filtreleyebilirsin.
</p>

<form method="get" class="yonetim-isletme-filter" id="yonetimIsletmeFilter" data-lokasyon-api="<?= e(url('/api/lokasyon.php')) ?>">
    <div class="form-group">
        <label for="filtre_q">İsim / e-posta / telefon</label>
        <input
            class="crm-input"
            type="search"
            id="filtre_q"
            name="q"
            value="<?= e($filtreQ) ?>"
            placeholder="İşletme veya yetkili adı"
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
            <a class="btn btn-ghost btn-sm" href="<?= e(url('/pages/yonetim/isletmeler.php')) ?>">Temizle</a>
        <?php endif; ?>
    </div>
</form>

<p class="muted yonetim-isletme-filter__count">
    <?= count($rows) ?> işletme
    <?php if ($filtreAktif): ?>gösteriliyor<?php else: ?>toplam<?php endif; ?>
</p>

<?php if (!$rows): ?>
    <div class="crm-empty">
        <strong>Sonuç yok</strong>
        <p class="muted">Bu filtreye uyan işletme bulunamadı.</p>
        <?php if ($filtreAktif): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('/pages/yonetim/isletmeler.php')) ?>">Filtreyi temizle</a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="yonetim-biz-list">
        <?php foreach ($rows as $row): ?>
            <?php
            $komisyonYuzde = round((float) ($row['komisyon_orani'] ?? 0.1) * 100, 2);
            $odemeYuzde = round((float) ($row['odeme_kesinti_orani'] ?? 0.025) * 100, 2);
            $kurye = (float) ($row['kurye_ucreti'] ?? 29.90);
            ?>
            <article class="panel yonetim-biz-card" data-biz-card>
                <div class="yonetim-biz-card__top">
                    <img
                        class="yonetim-biz-card__logo"
                        src="<?= e(isletme_logo_url((int) $row['id'], $row['logo'] ?? null)) ?>"
                        alt=""
                        width="96"
                        height="48"
                    >
                    <div class="yonetim-biz-card__id">
                        <h2><?= e((string) $row['isletme_adi']) ?></h2>
                        <p class="muted">
                            <?= e((string) $row['isletme_turu']) ?>
                            · <?= e((string) $row['il']) ?> / <?= e((string) $row['ilce']) ?>
                        </p>
                        <?php
                        $kuryegoBagli = !empty($row['kuryego_entity_id']);
                        $kuryegoAcikListe = $kuryegoBagli && (int) ($row['kuryego_kullanim'] ?? 1) === 1;
                        if (!$kuryegoBagli) {
                            $kuryegoIbari = 'KuryeGO bağlı değil';
                            $kuryegoSinif = 'is-off';
                        } elseif ($kuryegoAcikListe) {
                            $kuryegoIbari = 'KuryeGO aktif';
                            $kuryegoSinif = 'is-on';
                        } else {
                            $kuryegoIbari = 'KuryeGO pasif';
                            $kuryegoSinif = 'is-off';
                        }
                        ?>
                        <p class="yonetim-biz-kuryego <?= e($kuryegoSinif) ?>"><?= e($kuryegoIbari) ?></p>
                    </div>
                    <?php if ((string) $row['durum'] === 'beklemede'): ?>
                        <span class="badge badge-beklemede">Beklemede</span>
                    <?php endif; ?>
                    <form method="post" class="yonetim-biz-card__switch">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="durum">
                        <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                        <input type="hidden" name="durum" value="pasif">
                        <label class="kampanya-toggle kampanya-toggle--inline">
                            <input type="checkbox" name="durum" value="aktif" <?= (string) $row['durum'] === 'aktif' ? 'checked' : '' ?> onchange="this.form.submit()">
                            <span><em class="is-on">Aktif</em><em class="is-off">Pasif</em></span>
                        </label>
                    </form>
                    <button type="button" class="btn btn-ghost btn-sm" data-biz-toggle>Detay</button>
                </div>

                <div class="yonetim-biz-card__grid" data-biz-panel hidden>
                    <dl class="yonetim-biz-card__meta">
                        <div>
                            <dt>Yetkili</dt>
                            <dd><?= e((string) $row['yetkili_ad']) ?></dd>
                        </div>
                        <div>
                            <dt>E-posta</dt>
                            <dd><?= e((string) $row['email']) ?></dd>
                        </div>
                        <div>
                            <dt>Telefon</dt>
                            <dd><?= e((string) ($row['telefon'] ?: '—')) ?></dd>
                        </div>
                    </dl>

                    <form method="post" class="yonetim-biz-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="oranlar">
                        <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                        <label>Muhasebe oranları</label>
                        <div class="yonetim-fee-grid">
                            <div class="form-group">
                                <label for="kurye-<?= (int) $row['id'] ?>">Kurye (₺)</label>
                                <input class="crm-input" type="number" step="0.01" min="0" id="kurye-<?= (int) $row['id'] ?>"
                                       name="kurye_ucreti" value="<?= e(number_format($kurye, 2, '.', '')) ?>" required>
                            </div>
                            <div class="form-group">
                                <label for="odeme-<?= (int) $row['id'] ?>">Ödeme (%)</label>
                                <input class="crm-input" type="number" step="0.01" min="0" max="100" id="odeme-<?= (int) $row['id'] ?>"
                                       name="odeme_yuzde" value="<?= e(rtrim(rtrim(number_format($odemeYuzde, 2, '.', ''), '0'), '.')) ?>" required>
                            </div>
                            <div class="form-group">
                                <label for="komisyon-<?= (int) $row['id'] ?>">Komisyon (%)</label>
                                <input class="crm-input" type="number" step="0.01" min="0" max="100" id="komisyon-<?= (int) $row['id'] ?>"
                                       name="komisyon_yuzde" value="<?= e(rtrim(rtrim(number_format($komisyonYuzde, 2, '.', ''), '0'), '.')) ?>" required>
                            </div>
                            <button class="btn btn-primary btn-sm" type="submit">Oranları kaydet</button>
                        </div>
                    </form>

                    <div class="yonetim-biz-form">
                        <label>KuryeGO bağlantısı</label>
                        <?php if (!empty($row['kuryego_entity_id'])): ?>
                            <?php $kuryegoAcik = (int) ($row['kuryego_kullanim'] ?? 1) === 1; ?>
                            <p class="yonetim-biz-form__note">
                                Bağlı<?= !empty($row['kuryego_email']) ? ': ' . e((string) $row['kuryego_email']) : '' ?>
                                · hesap #<?= (int) $row['kuryego_entity_id'] ?>
                                · <?= $kuryegoAcik ? 'işletme kullanabilir' : 'kullanım kapalı, hesap duruyor' ?>
                            </p>
                            <form method="post" class="yonetim-biz-card__switch">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="kuryego_kullanim">
                                <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                <input type="hidden" name="kullanim" value="0">
                                <label class="kampanya-toggle kampanya-toggle--inline">
                                    <input type="checkbox" name="kullanim" value="1" <?= $kuryegoAcik ? 'checked' : '' ?> onchange="this.form.submit()">
                                    <span><em class="is-on">Aktif</em><em class="is-off">Pasif</em></span>
                                </label>
                            </form>
                        <?php else: ?>
                            <p class="yonetim-biz-form__note">Bağlı değil. İşletmenin kayıtlı bilgileriyle KuryeGO hesabı açılır.</p>
                            <form method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="kuryego_bagla">
                                <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                <button class="btn btn-primary btn-sm" type="submit">KuryeGO'ya bağla</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<script>
(function () {
  document.querySelectorAll('[data-biz-card]').forEach(function (card) {
    var btn = card.querySelector('[data-biz-toggle]');
    var panel = card.querySelector('[data-biz-panel]');
    if (!btn || !panel) return;
    btn.addEventListener('click', function () {
      var open = panel.hidden;
      panel.hidden = !open;
      card.classList.toggle('is-open', open);
      btn.textContent = open ? 'Kapat' : 'Detay';
    });
  });

  var form = document.getElementById('yonetimIsletmeFilter');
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

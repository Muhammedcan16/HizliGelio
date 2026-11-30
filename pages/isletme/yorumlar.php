<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('isletme');

$isletmeId = current_isletme_id($pdo);
if (!$isletmeId) {
    flash('error', 'İşletme bilgilerini tamamlamalısın.');
    redirect('/pages/auth/isletme_kayit.php?tamamla=1');
}

$allowedDurum = ['', 'cevapsiz', 'cevapli'];
$filtre = (string) ($_GET['durum'] ?? '');
if (!in_array($filtre, $allowedDurum, true)) {
    $filtre = '';
}

$yildizFiltre = isset($_GET['yildiz']) ? (int) $_GET['yildiz'] : 0;
if ($yildizFiltre < 1 || $yildizFiltre > 5) {
    $yildizFiltre = 0;
}

$buildQs = static function (?string $durum = null, ?int $yildiz = null) use ($filtre, $yildizFiltre): string {
    $d = $durum === null ? $filtre : $durum;
    $y = $yildiz === null ? $yildizFiltre : $yildiz;
    $params = [];
    if ($d !== '') {
        $params['durum'] = $d;
    }
    if ($y > 0) {
        $params['yildiz'] = $y;
    }
    $q = http_build_query($params);
    return '/pages/isletme/yorumlar.php' . ($q !== '' ? '?' . $q : '');
};

$returnPath = $buildQs();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'cevap');
    $yorumId = (int) ($_POST['yorum_id'] ?? 0);
    $postReturn = (string) ($_POST['return_to'] ?? $returnPath);
    if (!str_starts_with($postReturn, '/pages/isletme/yorumlar.php')) {
        $postReturn = $returnPath;
    }

    $own = $pdo->prepare('SELECT id FROM yorumlar WHERE id = ? AND isletme_id = ? LIMIT 1');
    $own->execute([$yorumId, $isletmeId]);
    if (!$own->fetch()) {
        flash('error', 'Yorum bulunamadı.');
        redirect($postReturn);
    }

    if ($action === 'cevap') {
        $cevap = trim((string) ($_POST['cevap'] ?? ''));
        if ($cevap === '') {
            flash('error', 'Cevap boş olamaz.');
            redirect($postReturn);
        }
        if (mb_strlen($cevap) > 1000) {
            flash('error', 'Cevap en fazla 1000 karakter olabilir.');
            redirect($postReturn);
        }
        $pdo->prepare(
            'UPDATE yorumlar SET cevap = ?, cevap_at = NOW() WHERE id = ? AND isletme_id = ?'
        )->execute([$cevap, $yorumId, $isletmeId]);
        flash('success', 'Cevabın kaydedildi.');
        redirect($postReturn);
    }

    if ($action === 'cevap_sil') {
        $pdo->prepare(
            'UPDATE yorumlar SET cevap = NULL, cevap_at = NULL WHERE id = ? AND isletme_id = ?'
        )->execute([$yorumId, $isletmeId]);
        flash('success', 'Cevap silindi.');
        redirect($postReturn);
    }

    redirect($postReturn);
}

$ozetStmt = $pdo->prepare(
    "SELECT COALESCE(AVG(yildiz), 0) AS avg_yildiz, COUNT(*) AS toplam,
            SUM(CASE WHEN cevap IS NULL OR cevap = '' THEN 1 ELSE 0 END) AS cevapsiz,
            SUM(CASE WHEN cevap IS NOT NULL AND cevap <> '' THEN 1 ELSE 0 END) AS cevapli
     FROM yorumlar WHERE isletme_id = ?"
);
$ozetStmt->execute([$isletmeId]);
$ozet = $ozetStmt->fetch() ?: ['avg_yildiz' => 0, 'toplam' => 0, 'cevapsiz' => 0, 'cevapli' => 0];

$yildizCounts = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
$ycStmt = $pdo->prepare(
    'SELECT yildiz, COUNT(*) AS adet FROM yorumlar WHERE isletme_id = ? GROUP BY yildiz'
);
$ycStmt->execute([$isletmeId]);
foreach ($ycStmt->fetchAll() as $row) {
    $y = (int) $row['yildiz'];
    if (isset($yildizCounts[$y])) {
        $yildizCounts[$y] = (int) $row['adet'];
    }
}

$sql = "SELECT y.*, k.ad AS musteri_ad, s.toplam AS siparis_toplam, s.created_at AS siparis_tarihi
     FROM yorumlar y
     JOIN kullanicilar k ON k.id = y.musteri_id
     JOIN siparisler s ON s.id = y.siparis_id
     WHERE y.isletme_id = ?";
$params = [$isletmeId];

if ($filtre === 'cevapsiz') {
    $sql .= " AND (y.cevap IS NULL OR y.cevap = '')";
} elseif ($filtre === 'cevapli') {
    $sql .= " AND y.cevap IS NOT NULL AND y.cevap <> ''";
}

if ($yildizFiltre > 0) {
    $sql .= ' AND y.yildiz = ?';
    $params[] = $yildizFiltre;
}

// Cevapsızlar üstte, yeniler önce; cevaplılar alta
$sql .= " ORDER BY
    CASE WHEN y.cevap IS NULL OR y.cevap = '' THEN 0 ELSE 1 END ASC,
    y.created_at DESC,
    y.id DESC";

$listStmt = $pdo->prepare($sql);
$listStmt->execute($params);
$yorumlar = $listStmt->fetchAll();

$pageTitle = 'Gelen yorumlar';
$isletmeNav = 'yorumlar';
require __DIR__ . '/../../includes/isletme_header.php';
?>

<p class="crm-lead">Cevapsız yorumlar üstte, yeniler önde. Filtreyle daraltıp hızlı yanıt verebilirsin.</p>

<div class="stats" style="margin-bottom:1.15rem">
    <div class="stat">
        <strong><?= e(number_format((float) $ozet['avg_yildiz'], 1, ',', '.')) ?></strong>
        <span>Ortalama puan</span>
    </div>
    <div class="stat">
        <strong><?= (int) $ozet['toplam'] ?></strong>
        <span>Toplam yorum</span>
    </div>
    <div class="stat">
        <strong><?= (int) $ozet['cevapsiz'] ?></strong>
        <span>Cevapsız</span>
    </div>
</div>

<div class="crm-filter-bar crm-filter-bar--orders crm-filter-bar--reviews">
    <div class="crm-filter-bar__chips" aria-label="Durum filtresi">
        <a class="crm-filter-chip<?= $filtre === '' ? ' is-active' : '' ?>" href="<?= e(url($buildQs('', $yildizFiltre))) ?>">
            Tümü <span><?= (int) $ozet['toplam'] ?></span>
        </a>
        <a class="crm-filter-chip<?= $filtre === 'cevapsiz' ? ' is-active' : '' ?>" href="<?= e(url($buildQs('cevapsiz', $yildizFiltre))) ?>">
            Cevapsız <span><?= (int) $ozet['cevapsiz'] ?></span>
        </a>
        <a class="crm-filter-chip<?= $filtre === 'cevapli' ? ' is-active' : '' ?>" href="<?= e(url($buildQs('cevapli', $yildizFiltre))) ?>">
            Cevaplı <span><?= (int) $ozet['cevapli'] ?></span>
        </a>
    </div>
    <div class="crm-filter-bar__period" aria-label="Puan filtresi">
        <a class="crm-period-tab<?= $yildizFiltre === 0 ? ' is-active' : '' ?>" href="<?= e(url($buildQs($filtre, 0))) ?>">Tüm puanlar</a>
        <?php for ($s = 5; $s >= 1; $s--): ?>
            <a class="crm-period-tab<?= $yildizFiltre === $s ? ' is-active' : '' ?>" href="<?= e(url($buildQs($filtre, $s))) ?>">
                <?= $s ?>★ <span class="crm-period-tab__count"><?= (int) $yildizCounts[$s] ?></span>
            </a>
        <?php endfor; ?>
    </div>
</div>

<?php if (!$yorumlar): ?>
    <div class="crm-empty">
        <strong>Yorum bulunamadı</strong>
        <p class="muted">
            <?php if ($filtre !== '' || $yildizFiltre > 0): ?>
                Bu filtreye uyan yorum yok. <a href="<?= e(url('/pages/isletme/yorumlar.php')) ?>">Filtreleri temizle</a>
            <?php else: ?>
                Teslim edilen siparişlerden sonra müşteri yorumları burada görünür.
            <?php endif; ?>
        </p>
    </div>
<?php else: ?>
    <div class="crm-review-list">
        <?php foreach ($yorumlar as $y): ?>
            <?php $hasCevap = trim((string) ($y['cevap'] ?? '')) !== ''; ?>
            <article class="crm-review-card<?= $hasCevap ? '' : ' crm-review-card--open' ?>">
                <div class="crm-review-card__head">
                    <div>
                        <strong><?= e((string) $y['musteri_ad']) ?></strong>
                        <small>
                            Sipariş #<?= (int) $y['siparis_id'] ?>
                            · <?= e(money((float) $y['siparis_toplam'])) ?>
                            · <?= e(date('d.m.Y H:i', strtotime((string) $y['created_at']))) ?>
                            <?php if (!$hasCevap): ?>
                                · <span class="crm-review-card__await">Cevap bekliyor</span>
                            <?php endif; ?>
                        </small>
                    </div>
                    <div class="crm-review-card__stars">
                        <?= stars_html((float) $y['yildiz'], 0) ?>
                    </div>
                </div>

                <?php if (!empty($y['yorum'])): ?>
                    <p class="crm-review-card__text"><?= nl2br(e((string) $y['yorum'])) ?></p>
                <?php else: ?>
                    <p class="crm-review-card__text muted">Müşteri yalnızca puan verdi.</p>
                <?php endif; ?>

                <?php if ($hasCevap): ?>
                    <div class="crm-review-reply">
                        <div class="crm-review-reply__label">İşletme cevabı · <?= e(date('d.m.Y H:i', strtotime((string) $y['cevap_at']))) ?></div>
                        <p><?= nl2br(e((string) $y['cevap'])) ?></p>
                        <form method="post" class="crm-review-reply__edit">
                            <?= csrf_field() ?>
                            <input type="hidden" name="yorum_id" value="<?= (int) $y['id'] ?>">
                            <input type="hidden" name="action" value="cevap">
                            <input type="hidden" name="return_to" value="<?= e($returnPath) ?>">
                            <label class="visually-hidden" for="cevap-<?= (int) $y['id'] ?>">Cevabı güncelle</label>
                            <textarea class="crm-input" id="cevap-<?= (int) $y['id'] ?>" name="cevap" rows="2" maxlength="1000" required><?= e((string) $y['cevap']) ?></textarea>
                            <div class="crm-review-reply__actions">
                                <button type="submit" class="btn btn-primary btn-sm">Güncelle</button>
                                <button type="submit" class="btn btn-ghost btn-sm" form="silCevap-<?= (int) $y['id'] ?>" data-confirm="Cevap silinsin mi?">Sil</button>
                            </div>
                        </form>
                        <form method="post" id="silCevap-<?= (int) $y['id'] ?>" hidden>
                            <?= csrf_field() ?>
                            <input type="hidden" name="yorum_id" value="<?= (int) $y['id'] ?>">
                            <input type="hidden" name="action" value="cevap_sil">
                            <input type="hidden" name="return_to" value="<?= e($returnPath) ?>">
                        </form>
                    </div>
                <?php else: ?>
                    <form method="post" class="crm-review-compose">
                        <?= csrf_field() ?>
                        <input type="hidden" name="yorum_id" value="<?= (int) $y['id'] ?>">
                        <input type="hidden" name="action" value="cevap">
                        <input type="hidden" name="return_to" value="<?= e($returnPath) ?>">
                        <label for="yeni-cevap-<?= (int) $y['id'] ?>">Cevap yaz</label>
                        <textarea class="crm-input" id="yeni-cevap-<?= (int) $y['id'] ?>" name="cevap" rows="2" maxlength="1000" required placeholder="Müşteriye yanıtın…"></textarea>
                        <button type="submit" class="btn btn-primary btn-sm">Cevabı gönder</button>
                    </form>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/isletme_footer.php'; ?>

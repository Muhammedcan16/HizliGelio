<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('yonetici');

$user = current_user();
$seciliId = (int) ($_GET['isletme_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $isletmeId = (int) ($_POST['isletme_id'] ?? 0);
    $mesaj = trim((string) ($_POST['mesaj'] ?? ''));

    $own = $pdo->prepare('SELECT id FROM isletmeler WHERE id = ? LIMIT 1');
    $own->execute([$isletmeId]);
    if (!$own->fetch() || $mesaj === '') {
        flash('error', 'Geçersiz işletme veya boş mesaj.');
        redirect('/pages/yonetim/destek.php' . ($isletmeId ? ('?isletme_id=' . $isletmeId) : ''));
    }

    $stmt = $pdo->prepare(
        "INSERT INTO isletme_destek_mesajlari (isletme_id, gonderen, kullanici_id, mesaj, okundu)
         VALUES (?, 'destek', ?, ?, 0)"
    );
    $stmt->execute([$isletmeId, (int) $user['id'], $mesaj]);
    flash('success', 'Yanıt gönderildi.');
    redirect('/pages/yonetim/destek.php?isletme_id=' . $isletmeId);
}

$threads = $pdo->query(
    "SELECT i.id, i.isletme_adi,
            (SELECT m.mesaj FROM isletme_destek_mesajlari m WHERE m.isletme_id = i.id ORDER BY m.id DESC LIMIT 1) AS son_mesaj,
            (SELECT m.created_at FROM isletme_destek_mesajlari m WHERE m.isletme_id = i.id ORDER BY m.id DESC LIMIT 1) AS son_tarih,
            (SELECT COUNT(*) FROM isletme_destek_mesajlari m WHERE m.isletme_id = i.id AND m.gonderen = 'isletme' AND m.okundu = 0) AS okunmamis
     FROM isletmeler i
     WHERE EXISTS (SELECT 1 FROM isletme_destek_mesajlari m WHERE m.isletme_id = i.id)
     ORDER BY son_tarih DESC"
)->fetchAll();

$mesajlar = [];
$seciliIsletme = null;
if ($seciliId > 0) {
    $biz = $pdo->prepare('SELECT * FROM isletmeler WHERE id = ? LIMIT 1');
    $biz->execute([$seciliId]);
    $seciliIsletme = $biz->fetch() ?: null;
    if ($seciliIsletme) {
        $pdo->prepare(
            "UPDATE isletme_destek_mesajlari SET okundu = 1
             WHERE isletme_id = ? AND gonderen = 'isletme' AND okundu = 0"
        )->execute([$seciliId]);

        $msgStmt = $pdo->prepare(
            "SELECT m.*, k.ad AS gonderen_ad
             FROM isletme_destek_mesajlari m
             JOIN kullanicilar k ON k.id = m.kullanici_id
             WHERE m.isletme_id = ?
             ORDER BY m.created_at ASC, m.id ASC"
        );
        $msgStmt->execute([$seciliId]);
        $mesajlar = $msgStmt->fetchAll();
    }
}

$pageTitle = 'İşletme Destek';
$yonetimNav = 'destek';
require __DIR__ . '/../../includes/yonetim_header.php';
?>

<div class="section-head" style="margin-top:0">
    <div>
        <h1>İşletmeler Destek Birimi</h1>
        <p class="muted">İşletmelerden gelen mesajlara yanıt ver.</p>
    </div>
</div>

<div class="crm-support-admin">
    <aside class="crm-support-admin__list">
        <?php if (!$threads): ?>
            <p class="muted" style="padding:1rem;margin:0">Henüz destek mesajı yok.</p>
        <?php else: ?>
            <?php foreach ($threads as $t): ?>
                <a class="crm-support-admin__item<?= $seciliId === (int) $t['id'] ? ' is-active' : '' ?>"
                   href="<?= e(url('/pages/yonetim/destek.php?isletme_id=' . (int) $t['id'])) ?>">
                    <strong><?= e($t['isletme_adi']) ?></strong>
                    <small><?= e(mb_strimwidth((string) ($t['son_mesaj'] ?? ''), 0, 60, '…')) ?></small>
                    <?php if ((int) $t['okunmamis'] > 0): ?>
                        <span class="crm-nav-badge"><?= (int) $t['okunmamis'] ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        <?php endif; ?>
    </aside>

    <section class="crm-support-admin__thread">
        <?php if (!$seciliIsletme): ?>
            <div class="crm-empty" style="margin:1rem"><strong>Konuşma seç</strong><p class="muted">Soldan bir işletme seçerek yanıtla.</p></div>
        <?php else: ?>
            <div class="crm-chat">
                <div class="crm-chat__head">
                    <div>
                        <strong><?= e($seciliIsletme['isletme_adi']) ?></strong>
                        <small><?= e($seciliIsletme['il'] . ' / ' . $seciliIsletme['ilce']) ?></small>
                    </div>
                </div>
                <div class="crm-chat__body" id="crmChatBody">
                    <?php foreach ($mesajlar as $m): ?>
                        <?php $mine = $m['gonderen'] === 'destek'; ?>
                        <div class="crm-bubble<?= $mine ? ' crm-bubble--mine' : ' crm-bubble--theirs' ?>">
                            <div class="crm-bubble__meta">
                                <?= $mine ? 'Destek' : e((string) $m['gonderen_ad']) ?>
                                · <?= e(date('d.m.Y H:i', strtotime((string) $m['created_at']))) ?>
                            </div>
                            <p><?= nl2br(e((string) $m['mesaj'])) ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
                <form method="post" class="crm-chat__compose">
                    <?= csrf_field() ?>
                    <input type="hidden" name="isletme_id" value="<?= (int) $seciliIsletme['id'] ?>">
                    <textarea class="crm-input" name="mesaj" rows="2" required maxlength="2000" placeholder="Yanıt yaz…"></textarea>
                    <button class="btn btn-primary" type="submit">Gönder</button>
                </form>
            </div>
            <script>
            (function () {
              var el = document.getElementById('crmChatBody');
              if (el) el.scrollTop = el.scrollHeight;
            })();
            </script>
        <?php endif; ?>
    </section>
</div>

<?php require __DIR__ . '/../../includes/yonetim_footer.php'; ?>

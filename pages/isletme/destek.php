<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('isletme');

$user = current_user();
$isletmeId = current_isletme_id($pdo);
if (!$isletmeId || !$user) {
    flash('error', 'İşletme bilgilerini tamamlamalısın.');
    redirect('/pages/auth/isletme_kayit.php?tamamla=1');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $mesaj = trim((string) ($_POST['mesaj'] ?? ''));
    if ($mesaj === '') {
        flash('error', 'Mesaj boş olamaz.');
        redirect('/pages/isletme/destek.php');
    }
    if (mb_strlen($mesaj) > 2000) {
        flash('error', 'Mesaj en fazla 2000 karakter olabilir.');
        redirect('/pages/isletme/destek.php');
    }

    $stmt = $pdo->prepare(
        "INSERT INTO isletme_destek_mesajlari (isletme_id, gonderen, kullanici_id, mesaj, okundu)
         VALUES (?, 'isletme', ?, ?, 0)"
    );
    $stmt->execute([$isletmeId, (int) $user['id'], $mesaj]);
    flash('success', 'Mesajın destek birimine iletildi.');
    redirect('/pages/isletme/destek.php');
}

$pdo->prepare(
    "UPDATE isletme_destek_mesajlari SET okundu = 1
     WHERE isletme_id = ? AND gonderen = 'destek' AND okundu = 0"
)->execute([$isletmeId]);

$msgStmt = $pdo->prepare(
    "SELECT m.*, k.ad AS gonderen_ad
     FROM isletme_destek_mesajlari m
     JOIN kullanicilar k ON k.id = m.kullanici_id
     WHERE m.isletme_id = ?
     ORDER BY m.created_at ASC, m.id ASC"
);
$msgStmt->execute([$isletmeId]);
$mesajlar = $msgStmt->fetchAll();

$pageTitle = 'İşletme Destek';
$isletmeNav = 'destek';
require __DIR__ . '/../../includes/isletme_header.php';
?>

<p class="crm-lead">İşletmeler Destek Birimi ile doğrudan yazış. Yanıtlar bu ekranda görünür.</p>

<div class="crm-chat">
    <div class="crm-chat__head">
        <div>
            <strong>İşletmeler Destek Birimi</strong>
            <small>Genelde aynı gün içinde dönüş yapılır</small>
        </div>
        <span class="crm-chat__status">Çevrimiçi</span>
    </div>

    <div class="crm-chat__body" id="crmChatBody">
        <?php if (!$mesajlar): ?>
            <div class="crm-chat__empty">
                <p>Henüz mesaj yok. Sipariş, ödeme veya panel sorunlarını buradan yazabilirsin.</p>
            </div>
        <?php else: ?>
            <?php foreach ($mesajlar as $m): ?>
                <?php $mine = $m['gonderen'] === 'isletme'; ?>
                <div class="crm-bubble<?= $mine ? ' crm-bubble--mine' : ' crm-bubble--theirs' ?>">
                    <div class="crm-bubble__meta">
                        <?= $mine ? 'Sen' : 'Destek Birimi' ?>
                        · <?= e(date('d.m.Y H:i', strtotime((string) $m['created_at']))) ?>
                    </div>
                    <p><?= nl2br(e((string) $m['mesaj'])) ?></p>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <form method="post" class="crm-chat__compose">
        <?= csrf_field() ?>
        <label class="visually-hidden" for="mesaj">Mesaj</label>
        <textarea class="crm-input" id="mesaj" name="mesaj" rows="2" required maxlength="2000" placeholder="Mesajını yaz…"></textarea>
        <button class="btn btn-primary" type="submit">Gönder</button>
    </form>
</div>

<script>
(function () {
  var el = document.getElementById('crmChatBody');
  if (el) el.scrollTop = el.scrollHeight;
})();
</script>

<?php require __DIR__ . '/../../includes/isletme_footer.php'; ?>

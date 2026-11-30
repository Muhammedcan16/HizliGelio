<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('musteri');

$user = current_user();
$kod = strtoupper(trim((string) ($_GET['kod'] ?? '')));

if ($kod === '') {
    flash('error', 'Kupon kodu bulunamadı.');
    redirect('/pages/musteri/index.php');
}

$stmt = $pdo->prepare(
    'SELECT * FROM musteri_kuponlar WHERE kod = ? AND musteri_id = ? LIMIT 1'
);
$stmt->execute([$kod, (int) $user['id']]);
$kupon = $stmt->fetch();

if (!$kupon) {
    flash('error', 'Bu kupon size ait değil veya bulunamadı.');
    redirect('/pages/musteri/index.php');
}

$ids = kupon_isletme_ids($kupon['isletme_ids'] ?? null);
$isletmeAdlari = kupon_isletme_adlari($pdo, $ids);
$indirimMetni = ((string) $kupon['tip'] === 'tutar')
    ? money((float) $kupon['deger'])
    : '%' . (int) (float) $kupon['deger'];
$sureDoldu = strtotime((string) $kupon['expires_at']) < time();
$kullanildi = (int) $kupon['kullanildi'] === 1;

$pageTitle = 'Kupon detayı';
require __DIR__ . '/../../includes/header.php';
?>

<div class="panel coupon-detail">
    <div class="section-head" style="margin-top:0">
        <div>
            <p class="eyebrow">İndirim kuponu</p>
            <h1><?= e($indirimMetni) ?> indirim</h1>
        </div>
        <a class="btn btn-ghost" href="<?= e(url('/pages/musteri/index.php')) ?>">← Ana sayfa</a>
    </div>

    <div class="coupon-detail__code">
        <span>Kupon kodu</span>
        <strong><?= e($kupon['kod']) ?></strong>
    </div>

    <ul class="coupon-detail__list">
        <li>
            <strong>İndirim</strong>
            <span><?= e($indirimMetni) ?></span>
        </li>
        <li>
            <strong>Minimum sepet</strong>
            <span><?= e(money((float) $kupon['min_sepet'])) ?></span>
        </li>
        <li>
            <strong>Geçerli işletmeler</strong>
            <span><?= e(implode(', ', $isletmeAdlari)) ?></span>
        </li>
        <li>
            <strong>Son kullanma</strong>
            <span><?= e(date('d.m.Y H:i', strtotime((string) $kupon['expires_at']))) ?></span>
        </li>
        <li>
            <strong>Durum</strong>
            <span>
                <?php if ($kullanildi): ?>
                    Kullanıldı
                <?php elseif ($sureDoldu): ?>
                    Süresi doldu
                <?php else: ?>
                    Kullanıma hazır
                <?php endif; ?>
            </span>
        </li>
    </ul>

    <?php if (!empty($kupon['aciklama'])): ?>
        <p class="coupon-detail__note"><?= e((string) $kupon['aciklama']) ?></p>
    <?php endif; ?>

    <p class="muted">Ödeme adımında kupon kodunu yazarak indirimini uygula.</p>

    <?php if (!$kullanildi && !$sureDoldu): ?>
        <a class="btn btn-primary" href="<?= e(url('/pages/musteri/sepet.php')) ?>">Sepete git ve kullan</a>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>

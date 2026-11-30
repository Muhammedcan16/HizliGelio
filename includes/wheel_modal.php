<?php

declare(strict_types=1);

$wheelPrizes = kupon_oduller($pdo);
$wheelCanSpin = false;
$wheelLoggedIn = false;
$wheelBugunKuponUrl = '';
$userWheel = current_user();
if ($userWheel && ($userWheel['rol'] ?? '') === 'musteri') {
    $wheelLoggedIn = true;
    $wheelMusteriId = (int) $userWheel['id'];
    $wheelCanSpin = !cark_bugun_denendi_mi() && !kupon_bugun_cevrildi_mi($pdo, $wheelMusteriId);
    if (!$wheelCanSpin) {
        $bugunKupon = kupon_bugun($pdo, $wheelMusteriId);
        if ($bugunKupon && !empty($bugunKupon['kod'])) {
            $wheelBugunKuponUrl = url('/pages/musteri/kupon.php?kod=' . rawurlencode((string) $bugunKupon['kod']));
        }
    }
}

$n = max(1, count($wheelPrizes));
$conicParts = [];
foreach ($wheelPrizes as $i => $p) {
    $start = ($i / $n) * 360;
    $end = (($i + 1) / $n) * 360;
    $conicParts[] = e((string) $p['renk']) . ' ' . $start . 'deg ' . $end . 'deg';
}
$conic = implode(', ', $conicParts);
?>
<div class="wheel-modal" id="wheelModal" hidden>
    <div class="wheel-modal__backdrop" data-wheel-close></div>
    <div class="wheel-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="wheelModalTitle">
        <button type="button" class="wheel-modal__close" data-wheel-close aria-label="Kapat">×</button>
        <h2 id="wheelModalTitle">İndirim çarkı</h2>
        <p class="wheel-modal__lead">Çarkı çevir, yüzde veya tutar indirimi kazan. Kupon kodunu sepette kullan.</p>

        <div class="wheel-stage">
            <div class="wheel-pointer" aria-hidden="true"></div>
            <div
                class="wheel-disk"
                id="wheelDisk"
                style="background: conic-gradient(<?= $conic ?>);"
                data-segments="<?= (int) $n ?>"
            >
                <?php foreach ($wheelPrizes as $i => $p): ?>
                    <?php
                    $angle = (($i + 0.5) / $n) * 360;
                    $label = kupon_etiket_metni($p);
                    $isLight = renk_acik_mi((string) $p['renk']);
                    ?>
                    <span class="wheel-label<?= $isLight ? ' wheel-label--dark' : '' ?>" style="--a: <?= e((string) $angle) ?>deg"><?= e($label) ?></span>
                <?php endforeach; ?>
                <div class="wheel-hub">HG</div>
            </div>
        </div>

        <div class="wheel-actions">
            <button
                type="button"
                class="btn btn-primary<?= ($wheelLoggedIn && !$wheelCanSpin && $wheelBugunKuponUrl !== '') ? ' wheel-spin-btn--kupon' : '' ?>"
                id="wheelSpinBtn"
                data-spin-url="<?= e(url('/api/cark_cevir.php')) ?>"
                data-csrf="<?= e(csrf_token()) ?>"
                data-logged-in="<?= $wheelLoggedIn ? '1' : '0' ?>"
                data-can-spin="<?= $wheelCanSpin ? '1' : '0' ?>"
                data-kupon-url="<?= e($wheelBugunKuponUrl) ?>"
                <?= ($wheelLoggedIn && !$wheelCanSpin && $wheelBugunKuponUrl === '') ? 'disabled' : '' ?>
            >
                <?php if ($wheelLoggedIn && !$wheelCanSpin): ?>
                    <?= $wheelBugunKuponUrl !== '' ? 'Bugünkü kuponunu gör' : 'Bugün çevirdin' ?>
                <?php else: ?>
                    Çarkı çevir
                <?php endif; ?>
            </button>
        </div>

        <div class="wheel-result" id="wheelResult" hidden>
            <p class="wheel-result__msg" id="wheelResultMsg"></p>
            <div class="wheel-result__win" id="wheelResultWin" hidden>
                <div class="wheel-code-box">
                    <span>Kupon kodun</span>
                    <strong id="wheelResultKod"></strong>
                    <button type="button" class="btn btn-ghost btn-sm" id="wheelCopyKod">Kopyala</button>
                </div>
                <a class="btn btn-outline" id="wheelDetailLink" href="#">İndirim detaylarını gör</a>
            </div>
        </div>
    </div>
    <canvas id="confettiCanvas" class="confetti-canvas" aria-hidden="true"></canvas>
</div>

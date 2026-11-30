<?php

declare(strict_types=1);

/**
 * Çalışma saatleri form alanları.
 *
 * @var array<int, array{kapali:bool,acilis:string,kapanis:string}> $calismaSaatleri
 * @var bool $manuelKapali
 * @var string $idPrefix  HTML id öneki
 */

$calismaSaatleri = $calismaSaatleri ?? isletme_calisma_saatleri_varsayilan();
$manuelKapali = !empty($manuelKapali);
$idPrefix = $idPrefix ?? 'calisma';
$gunAdlari = isletme_gun_adlari();
?>
<label class="crm-check crm-calisma-manuel">
    <input type="checkbox" name="manuel_kapali" value="1"<?= $manuelKapali ? ' checked' : '' ?>>
    Şu an geçici olarak kapalıyım (sipariş alınmaz)
</label>
<p class="muted crm-calisma-hint">Açık olduğun günleri işaretle; kapalı günlerde sipariş alınmaz.</p>
<div class="crm-calisma-grid" data-calisma-grid>
    <?php foreach ($gunAdlari as $gunNo => $gunAd): ?>
        <?php
        $row = $calismaSaatleri[$gunNo] ?? ['kapali' => true, 'acilis' => '09:00', 'kapanis' => '22:00'];
        $kapali = !empty($row['kapali']);
        $acikId = $idPrefix . '_acik_' . $gunNo;
        $acilisId = $idPrefix . '_acilis_' . $gunNo;
        $kapanisId = $idPrefix . '_kapanis_' . $gunNo;
        ?>
        <div class="crm-calisma-row<?= $kapali ? ' is-closed' : '' ?>" data-calisma-row>
            <label class="crm-calisma-day" for="<?= e($acikId) ?>">
                <input
                    type="checkbox"
                    id="<?= e($acikId) ?>"
                    name="calisma[<?= (int) $gunNo ?>][acik]"
                    value="1"
                    data-calisma-open
                    <?= $kapali ? '' : ' checked' ?>
                >
                <span><?= e($gunAd) ?></span>
            </label>
            <div class="crm-calisma-times">
                <label class="crm-calisma-time" for="<?= e($acilisId) ?>">
                    <span>Açılış</span>
                    <input
                        class="crm-input"
                        type="time"
                        id="<?= e($acilisId) ?>"
                        name="calisma[<?= (int) $gunNo ?>][acilis]"
                        value="<?= e((string) $row['acilis']) ?>"
                    >
                </label>
                <span class="crm-calisma-sep" aria-hidden="true">–</span>
                <label class="crm-calisma-time" for="<?= e($kapanisId) ?>">
                    <span>Kapanış</span>
                    <input
                        class="crm-input"
                        type="time"
                        id="<?= e($kapanisId) ?>"
                        name="calisma[<?= (int) $gunNo ?>][kapanis]"
                        value="<?= e((string) $row['kapanis']) ?>"
                    >
                </label>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('isletme');

$isletmeId = current_isletme_id($pdo);
if (!$isletmeId) {
    flash('error', 'İşletme bilgilerini tamamlamalısın.');
    redirect('/pages/auth/isletme_kayit.php?tamamla=1');
}

kuryego_ensure_schema($pdo);
$isletmeIlStmt = $pdo->prepare(
    'SELECT id, il, ilce, mahalle, adres, isletme_adi, kuryego_entity_id, kuryego_email, kuryego_status, kuryego_kullanim
     FROM isletmeler WHERE id = ? LIMIT 1'
);
$isletmeIlStmt->execute([$isletmeId]);
$isletmeRow = $isletmeIlStmt->fetch() ?: [];
$isletmeIl = (string) ($isletmeRow['il'] ?? '');
$kuryegoKullanimAcik = (int) ($isletmeRow['kuryego_kullanim'] ?? 1) === 1;
$platformKuryeAktif = kuryego_bolgede_mi($isletmeIl) && $kuryegoKullanimAcik;
$platformKuryeMesaj = kuryego_bolgede_mi($isletmeIl)
    ? kuryego_kullanim_kapali_mesaj()
    : kuryego_bolge_yok_mesaj();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $action = (string) ($_POST['action'] ?? '');

    $stmt = $pdo->prepare(
        "SELECT s.*, k.ad AS musteri_ad, k.telefon AS musteri_telefon
         FROM siparisler s
         JOIN kullanicilar k ON k.id = s.musteri_id
         WHERE s.id = ? AND s.isletme_id = ? LIMIT 1"
    );
    $stmt->execute([$id, $isletmeId]);
    $siparis = $stmt->fetch();

    if (!$siparis) {
        flash('error', 'Sipariş bulunamadı.');
        redirect('/pages/isletme/kurye_cagir.php');
    }

    $durum = (string) $siparis['durum'];
    $modu = (string) ($siparis['teslimat_modu'] ?? '');

    if ($modu === 'kendi') {
        flash('error', 'Bu sipariş kendi kurye ile ilerliyor. Siparişler sayfasından yönet.');
        redirect('/pages/isletme/siparisler.php');
    }

    if ($action === 'cagir') {
        if (!$kuryegoKullanimAcik) {
            flash('error', kuryego_kullanim_kapali_mesaj());
        } elseif (!$platformKuryeAktif) {
            flash('error', $platformKuryeMesaj);
        } elseif (($isletmeRow['kuryego_status'] ?? '') === 'pending') {
            flash('error', 'KuryeGO hesabınız onay bekliyor. Onay sonrası platform kuryesi açılacak.');
        } elseif (($isletmeRow['kuryego_status'] ?? '') === 'error' || (empty($isletmeRow['kuryego_entity_id']) && empty($isletmeRow['kuryego_email']))) {
            flash('error', 'KuryeGO hesabı bağlı değil. Yönetim panelinden bağlanmalı veya kayıt sırasında oluşmuş olmalı.');
        } elseif ($durum !== 'hazirlaniyor' && $durum !== 'beklemede') {
            flash('error', 'Yalnızca hazırlanan siparişler için kurye çağırabilirsin.');
        } elseif (!empty($siparis['kurye_cagrildi_at'])) {
            flash('error', 'Bu sipariş için kurye zaten çağrıldı.');
        } else {
            $kalemStmt = $pdo->prepare(
                'SELECT urun_adi, adet FROM siparis_kalemleri WHERE siparis_id = ? ORDER BY id ASC'
            );
            $kalemStmt->execute([$id]);
            $ozet = [];
            foreach ($kalemStmt->fetchAll() as $k) {
                $ozet[] = ((int) $k['adet']) . '× ' . (string) $k['urun_adi'];
            }
            $siparis['paket_ozet'] = 'HG #' . $id . ( $ozet ? ' · ' . implode(', ', $ozet) : '');

            $created = kuryego_create_delivery_for_siparis($pdo, $siparis, $isletmeRow);
            if (!$created['ok']) {
                flash('error', 'KuryeGO: ' . ($created['error'] ?? 'Teslimat oluşturulamadı'));
            } else {
                $pdo->prepare(
                    "UPDATE siparisler
                     SET durum = 'hazirlaniyor', teslimat_modu = 'platform', kurye_cagrildi_at = NOW(),
                         kuryego_delivery_id = ?, kuryego_status = 'open', kuryego_synced_at = NOW()
                     WHERE id = ? AND isletme_id = ?"
                )->execute([$created['delivery_id'], $id, $isletmeId]);
                flash('success', 'Sipariş #' . $id . ' için KuryeGO kuryesi çağrıldı (#' . (int) $created['delivery_id'] . ').');
            }
        }
    } elseif ($action === 'sync') {
        $r = kuryego_sync_siparis($pdo, $id);
        if ($r['ok']) {
            flash('success', $r['changed'] ? ('Sipariş #' . $id . ' KuryeGO ile güncellendi.') : ('Sipariş #' . $id . ' zaten güncel.'));
        } else {
            flash('error', 'Senkron: ' . ($r['error'] ?? 'Başarısız'));
        }
    } elseif ($action === 'alindi') {
        if ($durum !== 'hazirlaniyor' && $durum !== 'beklemede') {
            flash('error', 'Paket yalnızca hazırlanan siparişlerden alınabilir.');
        } elseif (empty($siparis['kurye_cagrildi_at'])) {
            flash('error', 'Önce kurye çağırmalısın.');
        } else {
            if (!empty($siparis['kuryego_delivery_id'])) {
                kuryego_sync_siparis($pdo, $id);
                $check = $pdo->prepare('SELECT durum FROM siparisler WHERE id = ?');
                $check->execute([$id]);
                if ((string) $check->fetchColumn() === 'yolda') {
                    flash('success', 'Sipariş #' . $id . ' KuryeGO’dan yolda olarak geldi.');
                    redirect('/pages/isletme/kurye_cagir.php');
                }
            }
            $pdo->prepare(
                'UPDATE siparisler
                 SET durum = \'yolda\', kurye_alindi_at = NOW()
                 WHERE id = ? AND isletme_id = ?'
            )->execute([$id, $isletmeId]);
            flash('success', 'Sipariş #' . $id . ' yolda — kurye paketi teslim aldı.');
        }
    } elseif ($action === 'teslim') {
        if ($durum !== 'yolda') {
            flash('error', 'Yalnızca yoldaki siparişler teslim edilebilir.');
        } elseif ($modu === 'kendi') {
            flash('error', 'Kendi kurye siparişlerini Siparişler sayfasından teslim et.');
        } else {
            if (!empty($siparis['kuryego_delivery_id'])) {
                kuryego_sync_siparis($pdo, $id);
                $check = $pdo->prepare('SELECT durum FROM siparisler WHERE id = ?');
                $check->execute([$id]);
                if ((string) $check->fetchColumn() === 'teslim') {
                    flash('success', 'Sipariş #' . $id . ' KuryeGO’dan teslim olarak geldi.');
                    redirect('/pages/isletme/kurye_cagir.php');
                }
            }
            $pdo->prepare(
                'UPDATE siparisler
                 SET durum = \'teslim\', kurye_teslim_at = NOW()
                 WHERE id = ? AND isletme_id = ?'
            )->execute([$id, $isletmeId]);
            flash('success', 'Sipariş #' . $id . ' teslim edildi olarak güncellendi.');
        }
    } else {
        flash('error', 'Geçersiz işlem.');
    }

    redirect('/pages/isletme/kurye_cagir.php');
}

$hazirStmt = $pdo->prepare(
    "SELECT s.*, k.ad AS musteri_ad, k.telefon AS musteri_telefon
     FROM siparisler s
     JOIN kullanicilar k ON k.id = s.musteri_id
     WHERE s.isletme_id = ?
       AND s.durum IN ('hazirlaniyor', 'beklemede')
       AND (s.teslimat_modu IS NULL OR s.teslimat_modu = '' OR s.teslimat_modu = 'platform')
     ORDER BY (s.kurye_cagrildi_at IS NULL) DESC, s.created_at ASC"
);
$hazirStmt->execute([$isletmeId]);
$hazirlananlar = $hazirStmt->fetchAll();

$yoldaStmt = $pdo->prepare(
    "SELECT s.*, k.ad AS musteri_ad, k.telefon AS musteri_telefon
     FROM siparisler s
     JOIN kullanicilar k ON k.id = s.musteri_id
     WHERE s.isletme_id = ?
       AND s.durum = 'yolda'
       AND (s.teslimat_modu IS NULL OR s.teslimat_modu = '' OR s.teslimat_modu = 'platform')
     ORDER BY s.kurye_alindi_at DESC, s.created_at DESC"
);
$yoldaStmt->execute([$isletmeId]);
$yoldakiler = $yoldaStmt->fetchAll();

$kalemStmt = $pdo->prepare(
    'SELECT urun_adi, adet FROM siparis_kalemleri WHERE siparis_id = ? ORDER BY id ASC'
);

$pageTitle = 'Kurye çağır';
$isletmeNav = 'kurye';
require __DIR__ . '/../../includes/isletme_header.php';
?>

<p class="crm-lead">
    <?php if ($platformKuryeAktif): ?>
        Platform kuryesi KuryeGO üzerinden çağrılır; durum kurye panelinden senkron olur.
        Kendi kuryen varsa
        <a href="<?= e(url('/pages/isletme/siparisler.php')) ?>">Siparişler</a>
        sayfasından «Kendi kuryemle gönder» seçeneğini kullan.
        <?php if (empty($isletmeRow['kuryego_entity_id']) && empty($isletmeRow['kuryego_email'])): ?>
            <br><strong>Uyarı:</strong> KuryeGO hesabı henüz bağlanmamış — yönetim panelinden işletmeye KuryeGO girişi bağlanmalı.
        <?php elseif (($isletmeRow['kuryego_status'] ?? '') !== '' && ($isletmeRow['kuryego_status'] ?? '') !== 'active'): ?>
            <br><strong>KuryeGO durum:</strong> <?= e((string) $isletmeRow['kuryego_status']) ?>
        <?php endif; ?>
    <?php else: ?>
        Bölgenizde platform kuryesi henüz aktif değil.
        Teslimat için <a href="<?= e(url('/pages/isletme/siparisler.php')) ?>">Siparişler</a>
        üzerinden kendi kuryeni kullanabilirsin.
    <?php endif; ?>
</p>

<?php if (!$platformKuryeAktif): ?>
    <div class="crm-notice crm-notice--warn" role="status">
        <?= e($platformKuryeMesaj) ?>
    </div>
<?php endif; ?>

<section class="crm-kurye-section">
    <div class="crm-kurye-section__head">
        <h2>Hazırlanıyor</h2>
        <span class="crm-kurye-section__count"><?= count($hazirlananlar) ?></span>
    </div>

    <?php if (!$hazirlananlar): ?>
        <div class="crm-empty crm-empty--compact">
            <p class="muted">Kurye bekleyen hazır sipariş yok.</p>
        </div>
    <?php else: ?>
        <div class="crm-order-list">
            <?php foreach ($hazirlananlar as $siparis): ?>
                <?php
                $kalemStmt->execute([(int) $siparis['id']]);
                $kalemler = $kalemStmt->fetchAll();
                $cagrildi = !empty($siparis['kurye_cagrildi_at']);
                ?>
                <article class="crm-order<?= $cagrildi ? ' crm-order--kurye' : ' crm-order--urgent' ?>">
                    <div class="crm-order__head">
                        <div class="crm-order__id">
                            <span class="crm-order__hash">#<?= (int) $siparis['id'] ?></span>
                            <div>
                                <strong><?= e((string) $siparis['musteri_ad']) ?></strong>
                                <small>
                                    <?= e(date('d.m.Y H:i', strtotime((string) $siparis['created_at']))) ?>
                                    <?php if (!empty($siparis['musteri_telefon'])): ?>
                                        · <?= e((string) $siparis['musteri_telefon']) ?>
                                    <?php endif; ?>
                                </small>
                            </div>
                        </div>
                        <div class="crm-order__meta">
                            <span class="crm-order__total"><?= e(money((float) $siparis['toplam'])) ?></span>
                            <?php if ($cagrildi): ?>
                                <span class="badge badge-yolda">Kurye yolda işletmeye</span>
                            <?php else: ?>
                                <span class="badge badge-hazirlaniyor">Hazırlanıyor</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <ul class="crm-order__items">
                        <?php foreach ($kalemler as $kalem): ?>
                            <li>
                                <span class="crm-order__qty"><?= (int) $kalem['adet'] ?>×</span>
                                <div><strong><?= e((string) $kalem['urun_adi']) ?></strong></div>
                            </li>
                        <?php endforeach; ?>
                    </ul>

                    <div class="crm-order__info">
                        <div>
                            <span>Adres</span>
                            <p><?= e((string) $siparis['teslimat_adresi']) ?></p>
                        </div>
                        <?php if ($cagrildi): ?>
                            <div>
                                <span>Kurye çağrıldı</span>
                                <p><?= e(date('d.m.Y H:i', strtotime((string) $siparis['kurye_cagrildi_at']))) ?></p>
                            </div>
                            <?php if (!empty($siparis['kuryego_delivery_id'])): ?>
                                <div>
                                    <span>KuryeGO</span>
                                    <p>
                                        #<?= (int) $siparis['kuryego_delivery_id'] ?>
                                        <?php if (!empty($siparis['kuryego_status'])): ?>
                                            · <?= e((string) $siparis['kuryego_status']) ?>
                                        <?php endif; ?>
                                        <?php if (!empty($siparis['kuryego_courier_name'])): ?>
                                            · <?= e((string) $siparis['kuryego_courier_name']) ?>
                                        <?php endif; ?>
                                    </p>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>

                    <div class="crm-order__actions crm-kurye-actions">
                        <?php if (!$cagrildi): ?>
                            <?php if ($platformKuryeAktif): ?>
                                <form method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $siparis['id'] ?>">
                                    <input type="hidden" name="action" value="cagir">
                                    <button class="btn btn-primary" type="submit">Kurye çağır</button>
                                </form>
                            <?php else: ?>
                                <button
                                    type="button"
                                    class="btn btn-primary is-disabled"
                                    aria-disabled="true"
                                    title="<?= e($platformKuryeMesaj) ?>"
                                    data-kuryego-unavailable
                                    data-kuryego-message="<?= e($platformKuryeMesaj) ?>"
                                >Kurye çağır</button>
                            <?php endif; ?>
                        <?php else: ?>
                            <?php if (!empty($siparis['kuryego_delivery_id'])): ?>
                                <form method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $siparis['id'] ?>">
                                    <input type="hidden" name="action" value="sync">
                                    <button class="btn btn-ghost" type="submit">KuryeGO senkron</button>
                                </form>
                            <?php endif; ?>
                            <form method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int) $siparis['id'] ?>">
                                <input type="hidden" name="action" value="alindi">
                                <button class="btn btn-primary" type="submit">Paket teslim alındı</button>
                            </form>
                            <p class="crm-kurye-hint muted">Kurye işletmeye geldiğinde işaretle — sipariş <strong>Yolda</strong> olur. KuryeGO kuryesi aldıysa senkron yeter.</p>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section class="crm-kurye-section">
    <div class="crm-kurye-section__head">
        <h2>Yolda</h2>
        <span class="crm-kurye-section__count"><?= count($yoldakiler) ?></span>
    </div>

    <?php if (!$yoldakiler): ?>
        <div class="crm-empty crm-empty--compact">
            <p class="muted">Teslimatta sipariş yok.</p>
        </div>
    <?php else: ?>
        <div class="crm-order-list">
            <?php foreach ($yoldakiler as $siparis): ?>
                <?php
                $kalemStmt->execute([(int) $siparis['id']]);
                $kalemler = $kalemStmt->fetchAll();
                ?>
                <article class="crm-order crm-order--yolda">
                    <div class="crm-order__head">
                        <div class="crm-order__id">
                            <span class="crm-order__hash">#<?= (int) $siparis['id'] ?></span>
                            <div>
                                <strong><?= e((string) $siparis['musteri_ad']) ?></strong>
                                <small>
                                    Alındı:
                                    <?= !empty($siparis['kurye_alindi_at'])
                                        ? e(date('d.m.Y H:i', strtotime((string) $siparis['kurye_alindi_at'])))
                                        : '—' ?>
                                </small>
                            </div>
                        </div>
                        <div class="crm-order__meta">
                            <span class="crm-order__total"><?= e(money((float) $siparis['toplam'])) ?></span>
                            <span class="badge badge-yolda">Yolda</span>
                        </div>
                    </div>

                    <ul class="crm-order__items">
                        <?php foreach ($kalemler as $kalem): ?>
                            <li>
                                <span class="crm-order__qty"><?= (int) $kalem['adet'] ?>×</span>
                                <div><strong><?= e((string) $kalem['urun_adi']) ?></strong></div>
                            </li>
                        <?php endforeach; ?>
                    </ul>

                    <div class="crm-order__info">
                        <div>
                            <span>Adres</span>
                            <p><?= e((string) $siparis['teslimat_adresi']) ?></p>
                        </div>
                    </div>

                    <div class="crm-order__actions crm-kurye-actions">
                        <?php if (!empty($siparis['kuryego_delivery_id'])): ?>
                            <form method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int) $siparis['id'] ?>">
                                <input type="hidden" name="action" value="sync">
                                <button class="btn btn-ghost" type="submit">KuryeGO senkron</button>
                            </form>
                        <?php endif; ?>
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int) $siparis['id'] ?>">
                            <input type="hidden" name="action" value="teslim">
                            <button class="btn btn-primary" type="submit">Teslim edildi</button>
                        </form>
                        <p class="crm-kurye-hint muted">Kurye teslim bildirdiğinde işaretle — durum <strong>Teslim edildi</strong> olur. KuryeGO’da delivered ise senkron yeter.</p>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../../includes/isletme_footer.php'; ?>

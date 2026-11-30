<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login('musteri');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/pages/musteri/sepet.php');
}

verify_csrf();

$user = current_user();
$musteriId = (int) $user['id'];
sepet_fiyatlari_yenile($pdo);
$cart = cart();
$cartIsletmeId = cart_isletme_id();

if (!$cart || !$cartIsletmeId) {
    flash('error', 'Sepetin boş.');
    redirect('/pages/musteri/sepet.php');
}

ensure_isletme_calisma_columns($pdo);
$isletmeChk = $pdo->prepare(
    'SELECT durum, calisma_saatleri, manuel_kapali, isletme_adi
     FROM isletmeler WHERE id = ? LIMIT 1'
);
$isletmeChk->execute([$cartIsletmeId]);
$isletmeRow = $isletmeChk->fetch();
if (!$isletmeRow || !isletme_acik_mi($isletmeRow)) {
    flash('error', $isletmeRow ? isletme_kapali_mesaj($isletmeRow) : 'İşletme bulunamadı.');
    redirect('/pages/musteri/sepet.php');
}

$adresModu = (string) ($_POST['adres_modu'] ?? 'yeni');
$odemeYontemi = (string) ($_POST['odeme_yontemi'] ?? 'nakit');
$odemeModu = (string) ($_POST['odeme_modu'] ?? 'yeni');
$notlar = trim((string) ($_POST['notlar'] ?? ''));

if (!in_array($odemeYontemi, ['nakit', 'kapida_pos', 'kredi_karti'], true)) {
    flash('error', 'Geçersiz ödeme yöntemi.');
    redirect('/pages/musteri/sepet.php');
}

$il = '';
$ilce = '';
$mahalle = '';
$adresDetay = '';
$adresId = 0;

if ($adresModu === 'kayitli') {
    $adresId = (int) ($_POST['adres_id'] ?? 0);
    $stmt = $pdo->prepare('SELECT * FROM musteri_adresler WHERE id = ? AND musteri_id = ? LIMIT 1');
    $stmt->execute([$adresId, $musteriId]);
    $kayitliAdres = $stmt->fetch();
    if (!$kayitliAdres) {
        flash('error', 'Seçilen adres bulunamadı.');
        redirect('/pages/musteri/sepet.php');
    }
    $il = (string) $kayitliAdres['il'];
    $ilce = (string) $kayitliAdres['ilce'];
    $mahalle = (string) $kayitliAdres['mahalle'];
    $adresDetay = (string) $kayitliAdres['adres_detay'];
} else {
    $il = trim((string) ($_POST['il'] ?? ''));
    $ilce = trim((string) ($_POST['ilce'] ?? ''));
    $mahalle = trim((string) ($_POST['mahalle'] ?? ''));
    $adresDetay = trim((string) ($_POST['adres_detay'] ?? ''));

    if ($il === '' || $ilce === '' || $mahalle === '' || $adresDetay === '') {
        flash('error', 'İl, ilçe, mahalle ve adres detayı zorunlu.');
        redirect('/pages/musteri/sepet.php');
    }
    if (!location_valid($il, $ilce, $mahalle)) {
        flash('error', 'Seçilen il / ilçe / mahalle geçersiz.');
        redirect('/pages/musteri/sepet.php');
    }
}

$kartSon4 = null;
$kaydedilecekKart = null;
$odemeYontemiDb = $odemeYontemi;

if ($odemeYontemi === 'kredi_karti') {
    $odemeYontemiDb = 'kart';
    if ($odemeModu === 'kayitli') {
        $kartId = (int) ($_POST['kart_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT * FROM musteri_kartlar WHERE id = ? AND musteri_id = ? LIMIT 1');
        $stmt->execute([$kartId, $musteriId]);
        $kayitliKart = $stmt->fetch();
        if (!$kayitliKart) {
            flash('error', 'Seçilen kart bulunamadı.');
            redirect('/pages/musteri/sepet.php');
        }
        $kartSon4 = (string) $kayitliKart['son4'];
    } else {
        $kartNo = (string) ($_POST['kart_no'] ?? '');
        $kartSahibi = trim((string) ($_POST['kart_sahibi'] ?? ''));
        $kartSkt = trim((string) ($_POST['kart_skt'] ?? ''));
        $kartCvv = (string) ($_POST['kart_cvv'] ?? '');
        [$kartAy, $kartYil] = parse_card_expiry($kartSkt);
        $kartHata = validate_card_input($kartNo, $kartSahibi, $kartAy, $kartYil, $kartCvv);
        if ($kartHata !== null) {
            flash('error', $kartHata);
            redirect('/pages/musteri/sepet.php');
        }

        $digits = normalize_card_number($kartNo);
        $kartSon4 = substr($digits, -4);
        if (isset($_POST['kart_kaydet'])) {
            $takma = trim((string) ($_POST['kart_takma_ad'] ?? ''));
            if ($takma === '') {
                flash('error', 'Kartı kaydetmek için takma ad zorunlu.');
                redirect('/pages/musteri/sepet.php');
            }
            $kaydedilecekKart = [
                'takma_ad' => $takma,
                'kart_sahibi' => $kartSahibi,
                'son4' => $kartSon4,
                'marka' => detect_card_brand($digits),
                'ay' => $kartAy,
                'yil' => $kartYil,
            ];
        }
    }
}

$adres = format_adres($il, $ilce, $mahalle, $adresDetay);

try {
    $pdo->beginTransaction();

    $isletmeCheck = $pdo->prepare('SELECT id FROM isletmeler WHERE id = ? FOR UPDATE');
    $isletmeCheck->execute([$cartIsletmeId]);
    if (!$isletmeCheck->fetch()) {
        throw new RuntimeException('İşletme bulunamadı.');
    }

    $toplam = 0.0;
    $kalemler = [];

    foreach ($cart as $item) {
        $stmt = $pdo->prepare(
            'SELECT * FROM urunler WHERE id = ? AND aktif = 1 AND isletme_id = ? FOR UPDATE'
        );
        $stmt->execute([(int) $item['urun_id'], $cartIsletmeId]);
        $urun = $stmt->fetch();

        if (!$urun) {
            throw new RuntimeException($item['ad'] . ' artık satışta değil.');
        }

        $adet = (int) $item['adet'];
        if ((int) $urun['stok'] < $adet) {
            throw new RuntimeException($urun['ad'] . ' için yeterli stok yok.');
        }

        $birim = (float) ($item['fiyat'] ?? $urun['fiyat']);
        $toplam += $birim * $adet;

        $secenekMetin = trim((string) ($item['secenek_ozet'] ?? ''));

        $kalemler[] = [
            'urun' => $urun,
            'adet' => $adet,
            'birim' => $birim,
            'secenekler' => $secenekMetin !== '' ? $secenekMetin : null,
        ];
    }

    $araToplam = $toplam;
    $indirimTutari = 0.0;
    $kuponKodu = null;
    $kuponKaynak = 'musteri';
    $isletmeKuponId = 0;
    $aktifKupon = aktif_kupon();
    if ($aktifKupon) {
        $sonuc = kupon_dogrula($pdo, $musteriId, (string) $aktifKupon['kod'], $araToplam, $cartIsletmeId);
        if (!$sonuc['ok']) {
            throw new RuntimeException($sonuc['message']);
        }
        $indirimTutari = (float) $sonuc['indirim'];
        $kuponKodu = (string) $sonuc['kupon']['kod'];
        $kuponKaynak = (string) ($sonuc['kupon']['kaynak'] ?? 'musteri');
        $isletmeKuponId = (int) ($sonuc['kupon']['isletme_kupon_id'] ?? 0);
        $toplam = max(0, round($araToplam - $indirimTutari, 2));
    }

    if ($adresModu === 'yeni' && isset($_POST['adres_kaydet'])) {
        $takmaAd = trim((string) ($_POST['takma_ad'] ?? ''));
        if ($takmaAd === '') {
            throw new RuntimeException('Adresi kaydetmek için takma ad zorunlu.');
        }
        $mevcutAdresler = musteri_adresler($pdo, $musteriId);
        $varsayilan = $mevcutAdresler ? 0 : 1;
        if ($varsayilan) {
            $pdo->prepare('UPDATE musteri_adresler SET varsayilan = 0 WHERE musteri_id = ?')->execute([$musteriId]);
        }
        $insAdres = $pdo->prepare(
            'INSERT INTO musteri_adresler (musteri_id, takma_ad, il, ilce, mahalle, adres_detay, varsayilan)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $insAdres->execute([$musteriId, $takmaAd, $il, $ilce, $mahalle, $adresDetay, $varsayilan]);
        if ($varsayilan) {
            set_musteri_varsayilan_adres($pdo, $musteriId, (int) $pdo->lastInsertId());
        }
    } elseif ($adresModu === 'kayitli' && $adresId > 0) {
        // Seçilen adresi kullanıcı profiline yansıt (header chip)
        $pdo->prepare(
            'UPDATE kullanicilar SET adres = ?, il = ?, ilce = ?, mahalle = ? WHERE id = ?'
        )->execute([$adresDetay, $il, $ilce, $mahalle, $musteriId]);
        $_SESSION['user']['adres'] = $adresDetay;
        $_SESSION['user']['il'] = $il;
        $_SESSION['user']['ilce'] = $ilce;
        $_SESSION['user']['mahalle'] = $mahalle;
    } else {
        $pdo->prepare(
            'UPDATE kullanicilar SET adres = ?, il = ?, ilce = ?, mahalle = ? WHERE id = ?'
        )->execute([$adresDetay, $il, $ilce, $mahalle, $musteriId]);
        $_SESSION['user']['adres'] = $adresDetay;
        $_SESSION['user']['il'] = $il;
        $_SESSION['user']['ilce'] = $ilce;
        $_SESSION['user']['mahalle'] = $mahalle;
    }

    if ($kaydedilecekKart !== null) {
        $insKart = $pdo->prepare(
            'INSERT INTO musteri_kartlar
             (musteri_id, takma_ad, kart_sahibi, son4, marka, son_kullanma_ay, son_kullanma_yil)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $insKart->execute([
            $musteriId,
            $kaydedilecekKart['takma_ad'],
            $kaydedilecekKart['kart_sahibi'],
            $kaydedilecekKart['son4'],
            $kaydedilecekKart['marka'],
            $kaydedilecekKart['ay'],
            $kaydedilecekKart['yil'],
        ]);
    }

    $siparis = $pdo->prepare(
        'INSERT INTO siparisler
         (musteri_id, isletme_id, durum, toplam, teslimat_adresi, notlar, odeme_yontemi, kart_son4, kupon_kodu, indirim_tutari)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $siparis->execute([
        $musteriId,
        $cartIsletmeId,
        'hazirlaniyor',
        $toplam,
        $adres,
        $notlar !== '' ? $notlar : null,
        $odemeYontemiDb,
        $kartSon4,
        $kuponKodu,
        $indirimTutari,
    ]);
    $siparisId = (int) $pdo->lastInsertId();

    if ($kuponKodu) {
        if ($kuponKaynak === 'isletme' && $isletmeKuponId > 0) {
            ensure_isletme_kuponlari_table($pdo);
            $pdo->prepare(
                'UPDATE isletme_kuponlari SET kullanim_sayisi = kullanim_sayisi + 1 WHERE id = ?'
            )->execute([$isletmeKuponId]);
        } else {
            $pdo->prepare(
                'UPDATE musteri_kuponlar SET kullanildi = 1, siparis_id = ? WHERE kod = ? AND musteri_id = ? AND kullanildi = 0'
            )->execute([$siparisId, $kuponKodu, $musteriId]);
        }
    }

    $kalemStmt = $pdo->prepare(
        'INSERT INTO siparis_kalemleri (siparis_id, urun_id, urun_adi, adet, birim_fiyat, secenekler)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stokStmt = $pdo->prepare('UPDATE urunler SET stok = stok - ? WHERE id = ?');

    foreach ($kalemler as $kalem) {
        $kalemStmt->execute([
            $siparisId,
            $kalem['urun']['id'],
            $kalem['urun']['ad'],
            $kalem['adet'],
            $kalem['birim'],
            $kalem['secenekler'] ?? null,
        ]);
        $stokStmt->execute([$kalem['adet'], $kalem['urun']['id']]);
    }

    $pdo->commit();
    cart_clear();
    flash('success', 'Siparişin alındı. Sipariş no: #' . $siparisId);
    redirect('/pages/musteri/siparislerim.php');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    flash('error', $e->getMessage());
    redirect('/pages/musteri/sepet.php');
}

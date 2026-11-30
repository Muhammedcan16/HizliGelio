<?php

declare(strict_types=1);

function app_config(string $key, mixed $default = null): mixed
{
    global $app;
    if (!str_contains($key, '.')) {
        return $app[$key] ?? $default;
    }

    $cur = $app;
    foreach (explode('.', $key) as $part) {
        if (!is_array($cur) || !array_key_exists($part, $cur)) {
            return $default;
        }
        $cur = $cur[$part];
    }

    return $cur;
}

function url(string $path = ''): string
{
    $base = rtrim((string) app_config('base_url', ''), '/');
    $path = '/' . ltrim($path, '/');
    return $base . ($path === '/' ? '/' : $path);
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function money(float|string $amount): string
{
    return number_format((float) $amount, 2, ',', '.') . ' ₺';
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function cart(): array
{
    $cart = $_SESSION['cart'] ?? [];
    if (!$cart) {
        if (!empty($_SESSION['cart_isletme_id'])) {
            unset($_SESSION['cart_isletme_id']);
        }
        return [];
    }

    // Sepet yalnızca tek işletmeye ait olabilir
    $isletmeId = null;
    foreach ($cart as $item) {
        $itemIsletme = (int) ($item['isletme_id'] ?? 0);
        if ($itemIsletme < 1) {
            continue;
        }
        if ($isletmeId === null) {
            $isletmeId = $itemIsletme;
            continue;
        }
        if ($itemIsletme !== $isletmeId) {
            // Bozuk sepet: temizle
            cart_clear();
            return [];
        }
    }

    if ($isletmeId !== null) {
        $_SESSION['cart_isletme_id'] = $isletmeId;
    }

    return $cart;
}

function cart_isletme_id(): ?int
{
    $cart = cart();
    if (!$cart) {
        return null;
    }
    $id = $_SESSION['cart_isletme_id'] ?? null;
    if ($id) {
        return (int) $id;
    }
    foreach ($cart as $item) {
        if (!empty($item['isletme_id'])) {
            $_SESSION['cart_isletme_id'] = (int) $item['isletme_id'];
            return (int) $item['isletme_id'];
        }
    }
    return null;
}

function cart_clear(): void
{
    $_SESSION['cart'] = [];
    unset($_SESSION['cart_isletme_id'], $_SESSION['cart_switch_to'], $_SESSION['aktif_kupon']);
}

function kupon_isletme_ids(?string $json): ?array
{
    if ($json === null || $json === '') {
        return null;
    }
    $decoded = json_decode($json, true);
    if (!is_array($decoded) || !$decoded) {
        return null;
    }
    return array_values(array_map('intval', $decoded));
}

function kupon_etiket_metni(array $odul): string
{
    $etiket = trim((string) ($odul['etiket'] ?? ''));
    if ($etiket !== '') {
        return $etiket;
    }
    $tip = (string) ($odul['tip'] ?? '');
    if ($tip === 'bos') {
        return 'Tekrar';
    }
    if ($tip === 'tutar') {
        return (string) ((int) (float) $odul['deger']) . '₺';
    }
    return '%' . (string) ((int) (float) $odul['deger']);
}

function renk_acik_mi(string $hex): bool
{
    $hex = ltrim(trim($hex), '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    if (strlen($hex) !== 6 || !ctype_xdigit($hex)) {
        return false;
    }
    $r = hexdec(substr($hex, 0, 2));
    $g = hexdec(substr($hex, 2, 2));
    $b = hexdec(substr($hex, 4, 2));
    return ((0.299 * $r) + (0.587 * $g) + (0.114 * $b)) / 255 > 0.72;
}

function kupon_kod_uret(PDO $pdo): string
{
    do {
        $kod = 'HG' . strtoupper(bin2hex(random_bytes(4)));
        $stmt = $pdo->prepare('SELECT id FROM musteri_kuponlar WHERE kod = ? LIMIT 1');
        $stmt->execute([$kod]);
        $exists = (bool) $stmt->fetch();
    } while ($exists);

    return $kod;
}

function kupon_oduller(PDO $pdo): array
{
    return $pdo->query(
        'SELECT * FROM kupon_oduller WHERE aktif = 1 ORDER BY sira ASC, id ASC'
    )->fetchAll();
}

function kupon_bugun_cevrildi_mi(PDO $pdo, int $musteriId): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM musteri_kuponlar WHERE musteri_id = ? AND DATE(created_at) = CURDATE()'
    );
    $stmt->execute([$musteriId]);
    return (int) $stmt->fetchColumn() > 0;
}

/**
 * Bugün çarktan kazanılan kupon (varsa).
 */
function kupon_bugun(PDO $pdo, int $musteriId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT * FROM musteri_kuponlar
         WHERE musteri_id = ? AND DATE(created_at) = CURDATE()
         ORDER BY id DESC
         LIMIT 1'
    );
    $stmt->execute([$musteriId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** Bugün boş dilime düştüyse de sayılır — session ile takip */
function cark_bugun_denendi_mi(): bool
{
    return ($_SESSION['cark_son_tarih'] ?? '') === date('Y-m-d');
}

function cark_bugun_isaretle(): void
{
    $_SESSION['cark_son_tarih'] = date('Y-m-d');
}

function kupon_isletme_adlari(PDO $pdo, ?array $ids): array
{
    if ($ids === null) {
        return ['Tüm işletmeler'];
    }
    if (!$ids) {
        return ['Tüm işletmeler'];
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT isletme_adi FROM isletmeler WHERE id IN ($placeholders) ORDER BY isletme_adi ASC");
    $stmt->execute($ids);
    $adlar = $stmt->fetchAll(PDO::FETCH_COLUMN);
    return $adlar ?: ['Belirtilen işletmeler'];
}

function kupon_sart_mesaji(): string
{
    return 'Sepetiniz kuponunuzun şartlarına uygun değildir. Kupondan faydalanmak istiyorsanız lütfen kuponunuzun şartlarını inceleyiniz.';
}

function kupon_indirim_hesapla(array $kupon, float $araToplam): float
{
    $tip = (string) ($kupon['tip'] ?? '');
    $deger = (float) ($kupon['deger'] ?? 0);
    if ($tip === 'yuzde') {
        return round(min($araToplam, $araToplam * ($deger / 100)), 2);
    }
    if ($tip === 'tutar') {
        return round(min($araToplam, $deger), 2);
    }
    return 0.0;
}

/**
 * @return array{ok:bool,message:string,kupon?:array,indirim?:float}
 */
function kupon_dogrula(PDO $pdo, int $musteriId, string $kod, float $araToplam, ?int $isletmeId): array
{
    $kod = strtoupper(trim($kod));
    if ($kod === '') {
        return ['ok' => false, 'message' => 'Kupon kodu girin.'];
    }

    $stmt = $pdo->prepare(
        'SELECT * FROM musteri_kuponlar WHERE kod = ? AND musteri_id = ? LIMIT 1'
    );
    $stmt->execute([$kod, $musteriId]);
    $kupon = $stmt->fetch();

    if (!$kupon) {
        // İşletmenin tanımladığı genel kuponlar
        ensure_isletme_kuponlari_table($pdo);
        $bizStmt = $pdo->prepare(
            'SELECT * FROM isletme_kuponlari
             WHERE kod = ? AND aktif = 1
             LIMIT 1'
        );
        $bizStmt->execute([$kod]);
        $biz = $bizStmt->fetch();
        if (!$biz) {
            return ['ok' => false, 'message' => 'Kupon bulunamadı.'];
        }
        if ($isletmeId !== null && (int) $biz['isletme_id'] !== $isletmeId) {
            return ['ok' => false, 'sart' => true, 'message' => kupon_sart_mesaji()];
        }
        if (strtotime((string) $biz['expires_at']) < time()) {
            return ['ok' => false, 'message' => 'Bu kuponun süresi dolmuş.'];
        }
        $limit = $biz['kullanim_limiti'];
        if ($limit !== null && (int) $biz['kullanim_sayisi'] >= (int) $limit) {
            return ['ok' => false, 'message' => 'Bu kuponun kullanım limiti dolmuş.'];
        }
        $minSepet = (float) $biz['min_sepet'];
        if ($araToplam < $minSepet) {
            return ['ok' => false, 'sart' => true, 'message' => kupon_sart_mesaji()];
        }
        $kupon = [
            'kod' => (string) $biz['kod'],
            'etiket' => (string) $biz['etiket'],
            'tip' => (string) $biz['tip'],
            'deger' => (float) $biz['deger'],
            'min_sepet' => $minSepet,
            'isletme_ids' => json_encode([(int) $biz['isletme_id']]),
            'kaynak' => 'isletme',
            'isletme_kupon_id' => (int) $biz['id'],
            'kullanildi' => 0,
            'expires_at' => (string) $biz['expires_at'],
        ];
        $indirim = kupon_indirim_hesapla($kupon, $araToplam);
        if ($indirim <= 0) {
            return ['ok' => false, 'sart' => true, 'message' => kupon_sart_mesaji()];
        }
        return ['ok' => true, 'message' => 'Kupon uygulandı.', 'kupon' => $kupon, 'indirim' => $indirim];
    }

    if ((int) $kupon['kullanildi'] === 1) {
        return ['ok' => false, 'message' => 'Bu kupon daha önce kullanılmış.'];
    }
    if (strtotime((string) $kupon['expires_at']) < time()) {
        return ['ok' => false, 'message' => 'Bu kuponun süresi dolmuş.'];
    }

    $minSepet = (float) $kupon['min_sepet'];
    if ($araToplam < $minSepet) {
        return ['ok' => false, 'sart' => true, 'message' => kupon_sart_mesaji()];
    }

    $ids = kupon_isletme_ids($kupon['isletme_ids'] ?? null);
    if ($ids !== null && $isletmeId !== null && !in_array($isletmeId, $ids, true)) {
        return ['ok' => false, 'sart' => true, 'message' => kupon_sart_mesaji()];
    }

    $indirim = kupon_indirim_hesapla($kupon, $araToplam);
    if ($indirim <= 0) {
        return ['ok' => false, 'sart' => true, 'message' => kupon_sart_mesaji()];
    }

    $kupon['kaynak'] = 'musteri';
    return ['ok' => true, 'message' => 'Kupon uygulandı.', 'kupon' => $kupon, 'indirim' => $indirim];
}

function ensure_isletme_kuponlari_table(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS isletme_kuponlari (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            isletme_id INT UNSIGNED NOT NULL,
            kod VARCHAR(24) NOT NULL,
            etiket VARCHAR(80) NOT NULL,
            tip ENUM('yuzde','tutar') NOT NULL DEFAULT 'yuzde',
            deger DECIMAL(10,2) NOT NULL,
            min_sepet DECIMAL(10,2) NOT NULL DEFAULT 0,
            kullanim_limiti INT UNSIGNED NULL DEFAULT NULL,
            kullanim_sayisi INT UNSIGNED NOT NULL DEFAULT 0,
            aktif TINYINT(1) NOT NULL DEFAULT 1,
            expires_at DATETIME NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_isletme_kupon_kod (kod),
            KEY idx_isletme_kupon (isletme_id, aktif),
            CONSTRAINT fk_isletme_kupon_biz FOREIGN KEY (isletme_id) REFERENCES isletmeler(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $done = true;
}

function ensure_urun_kampanya_fiyat_column(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    try {
        $cols = $pdo->query('SHOW COLUMNS FROM urunler')->fetchAll();
        $has = false;
        foreach ($cols as $col) {
            if (strtolower((string) ($col['Field'] ?? '')) === 'kampanya_fiyat') {
                $has = true;
                break;
            }
        }
        if (!$has) {
            $pdo->exec(
                'ALTER TABLE urunler
                 ADD COLUMN kampanya_fiyat DECIMAL(10,2) NULL DEFAULT NULL AFTER fiyat'
            );
        }
    } catch (Throwable) {
    }
    $done = true;
}

function ensure_kampanya_plan(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $cols = [];
        foreach ($pdo->query('SHOW COLUMNS FROM isletme_kampanyalar')->fetchAll() as $col) {
            $cols[strtolower((string) ($col['Field'] ?? ''))] = true;
        }
        if (!isset($cols['baslangic'])) {
            $pdo->exec('ALTER TABLE isletme_kampanyalar ADD COLUMN baslangic DATE NULL DEFAULT NULL AFTER sira');
        }
        if (!isset($cols['bitis'])) {
            $pdo->exec('ALTER TABLE isletme_kampanyalar ADD COLUMN bitis DATE NULL DEFAULT NULL AFTER baslangic');
        }
        if (!isset($cols['kapsam'])) {
            $pdo->exec("ALTER TABLE isletme_kampanyalar ADD COLUMN kapsam ENUM('hepsi','secili') NOT NULL DEFAULT 'hepsi' AFTER bitis");
        }
        if (!isset($cols['indirim_tip'])) {
            $pdo->exec("ALTER TABLE isletme_kampanyalar ADD COLUMN indirim_tip ENUM('yuzde','tutar') NOT NULL DEFAULT 'yuzde' AFTER kapsam");
        }
        if (!isset($cols['indirim_deger'])) {
            $pdo->exec('ALTER TABLE isletme_kampanyalar ADD COLUMN indirim_deger DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER indirim_tip');
        }
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS isletme_kampanya_urunleri (
                kampanya_id INT UNSIGNED NOT NULL,
                urun_id INT UNSIGNED NOT NULL,
                PRIMARY KEY (kampanya_id, urun_id),
                CONSTRAINT fk_ku_kampanya FOREIGN KEY (kampanya_id) REFERENCES isletme_kampanyalar(id) ON DELETE CASCADE,
                CONSTRAINT fk_ku_urun FOREIGN KEY (urun_id) REFERENCES urunler(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    } catch (Throwable) {
    }
}

function ensure_indirim_tablolari(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS isletme_indirimler (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                isletme_id INT UNSIGNED NOT NULL,
                baslik VARCHAR(120) NOT NULL,
                tip ENUM('yuzde','tutar') NOT NULL DEFAULT 'yuzde',
                deger DECIMAL(10,2) NOT NULL,
                kapsam ENUM('hepsi','secili') NOT NULL DEFAULT 'hepsi',
                baslangic DATE NULL DEFAULT NULL,
                bitis DATE NULL DEFAULT NULL,
                aktif TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_indirim_isletme (isletme_id, aktif),
                CONSTRAINT fk_indirim_isletme FOREIGN KEY (isletme_id) REFERENCES isletmeler(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS isletme_indirim_urunleri (
                indirim_id INT UNSIGNED NOT NULL,
                urun_id INT UNSIGNED NOT NULL,
                PRIMARY KEY (indirim_id, urun_id),
                CONSTRAINT fk_iu_indirim FOREIGN KEY (indirim_id) REFERENCES isletme_indirimler(id) ON DELETE CASCADE,
                CONSTRAINT fk_iu_urun FOREIGN KEY (urun_id) REFERENCES urunler(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    } catch (Throwable) {
    }
}

function kampanya_aralik_kosulu(string $alias = ''): string
{
    $p = $alias !== '' ? $alias . '.' : '';

    return "({$p}baslangic IS NULL OR {$p}baslangic <= CURDATE()) AND ({$p}bitis IS NULL OR {$p}bitis >= CURDATE())";
}

/**
 * @return array{baslangic:?string,bitis:?string}
 */
function kampanya_form_araligi(array $post): array
{
    $bas = trim((string) ($post['baslangic'] ?? ''));
    $bit = trim((string) ($post['bitis'] ?? ''));
    $sure = (int) ($post['sure_gun'] ?? 0);
    $baslangic = preg_match('/^\d{4}-\d{2}-\d{2}$/', $bas) ? $bas : null;
    $bitis = preg_match('/^\d{4}-\d{2}-\d{2}$/', $bit) ? $bit : null;
    if ($sure > 0) {
        $start = $baslangic ?? date('Y-m-d');
        $bitis = date('Y-m-d', strtotime($start . ' +' . ($sure - 1) . ' days'));
        $baslangic = $start;
    }
    if ($baslangic !== null && $bitis !== null && $bitis < $baslangic) {
        $bitis = $baslangic;
    }

    return ['baslangic' => $baslangic, 'bitis' => $bitis];
}

function kampanya_form_kapsami(array $post): string
{
    return (string) ($post['kapsam'] ?? '') === 'secili' ? 'secili' : 'hepsi';
}

/**
 * @return array{tip:string,deger:float}|null
 */
function kampanya_form_indirimi(array $post): ?array
{
    $tip = (string) ($post['indirim_tip'] ?? 'yuzde') === 'tutar' ? 'tutar' : 'yuzde';
    $raw = trim((string) ($post['indirim_deger'] ?? ''));
    if ($raw === '') {
        return null;
    }
    $deger = (float) str_replace(',', '.', $raw);
    if ($deger <= 0 || ($tip === 'yuzde' && $deger > 100)) {
        return null;
    }

    return ['tip' => $tip, 'deger' => round($deger, 2)];
}

/**
 * @return list<int>
 */
function kampanya_form_urunleri(array $post): array
{
    $raw = $post['urun_ids'] ?? [];
    if (!is_array($raw)) {
        return [];
    }
    $ids = [];
    foreach ($raw as $id) {
        $n = (int) $id;
        if ($n > 0) {
            $ids[$n] = $n;
        }
    }

    return array_values($ids);
}

function kampanya_urun_bagla(PDO $pdo, string $table, string $fk, int $parentId, int $isletmeId, array $urunIds): void
{
    $allowed = [
        'isletme_kampanya_urunleri' => 'kampanya_id',
        'isletme_indirim_urunleri' => 'indirim_id',
    ];
    if (($allowed[$table] ?? '') !== $fk || $parentId < 1) {
        return;
    }
    $pdo->prepare('DELETE FROM ' . $table . ' WHERE ' . $fk . ' = ?')->execute([$parentId]);
    if ($urunIds === []) {
        return;
    }
    $marks = implode(',', array_fill(0, count($urunIds), '?'));
    $st = $pdo->prepare('SELECT id FROM urunler WHERE isletme_id = ? AND id IN (' . $marks . ')');
    $st->execute(array_merge([$isletmeId], $urunIds));
    $ok = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    $ins = $pdo->prepare('INSERT IGNORE INTO ' . $table . ' (' . $fk . ', urun_id) VALUES (?, ?)');
    foreach ($ok as $uid) {
        $ins->execute([$parentId, $uid]);
    }
}

function kampanya_sure_gun(?string $bas, ?string $bit): string
{
    if ($bas === null || $bas === '' || $bit === null || $bit === '') {
        return '';
    }
    $gun = (int) round((strtotime($bit) - strtotime($bas)) / 86400) + 1;

    return $gun > 0 ? (string) $gun : '';
}

function kampanya_tarih_metni(?string $bas, ?string $bit): string
{
    $basOk = $bas !== null && $bas !== '';
    $bitOk = $bit !== null && $bit !== '';
    if (!$basOk && !$bitOk) {
        return 'Süresiz';
    }
    $fmt = static function (string $gun): string {
        $ts = strtotime($gun);

        return $ts ? date('d.m.Y', $ts) : $gun;
    };
    if ($basOk && $bitOk) {
        return $fmt($bas) . ' – ' . $fmt($bit);
    }
    if ($basOk) {
        return $fmt((string) $bas) . ' tarihinden itibaren';
    }

    return $fmt((string) $bit) . ' tarihine kadar';
}

function kampanya_simdi_gecerli(?string $bas, ?string $bit): bool
{
    $bugun = date('Y-m-d');
    if ($bas !== null && $bas !== '' && $bas > $bugun) {
        return false;
    }
    if ($bit !== null && $bit !== '' && $bit < $bugun) {
        return false;
    }

    return true;
}

/**
 * @return array<int, list<array{tip:string,deger:float,kapsam:string,urunler:array<int,true>}>>
 */
function &urun_indirim_onbellek(): array
{
    static $cache = [];

    return $cache;
}

function urun_fiyatlarini_hazirla(PDO $pdo, int $isletmeId): void
{
    if ($isletmeId < 1) {
        return;
    }
    $cache = &urun_indirim_onbellek();
    if (array_key_exists($isletmeId, $cache)) {
        return;
    }
    ensure_indirim_tablolari($pdo);
    $st = $pdo->prepare(
        'SELECT id, tip, deger, kapsam
         FROM isletme_indirimler
         WHERE isletme_id = ? AND aktif = 1 AND ' . kampanya_aralik_kosulu()
    );
    $st->execute([$isletmeId]);
    $rows = $st->fetchAll();
    $list = [];
    $ids = [];
    foreach ($rows as $row) {
        $iid = (int) $row['id'];
        $ids[] = $iid;
        $list[$iid] = [
            'tip' => (string) $row['tip'],
            'deger' => (float) $row['deger'],
            'kapsam' => (string) $row['kapsam'],
            'urunler' => [],
        ];
    }
    if ($ids !== []) {
        $links = $pdo->query(
            'SELECT indirim_id, urun_id FROM isletme_indirim_urunleri WHERE indirim_id IN (' . implode(',', $ids) . ')'
        )->fetchAll();
        foreach ($links as $link) {
            $iid = (int) $link['indirim_id'];
            if (isset($list[$iid])) {
                $list[$iid]['urunler'][(int) $link['urun_id']] = true;
            }
        }
    }

    ensure_kampanya_plan($pdo);
    $vitrin = $pdo->prepare(
        'SELECT id, indirim_tip, indirim_deger, kapsam
         FROM isletme_kampanyalar
         WHERE isletme_id = ? AND aktif = 1 AND indirim_deger > 0 AND ' . kampanya_aralik_kosulu()
    );
    $vitrin->execute([$isletmeId]);
    $vitrinRows = $vitrin->fetchAll();
    $vitrinIds = [];
    foreach ($vitrinRows as $row) {
        $kid = 'k' . (int) $row['id'];
        $vitrinIds[] = (int) $row['id'];
        $list[$kid] = [
            'tip' => (string) $row['indirim_tip'],
            'deger' => (float) $row['indirim_deger'],
            'kapsam' => (string) $row['kapsam'],
            'urunler' => [],
        ];
    }
    if ($vitrinIds !== []) {
        $links = $pdo->query(
            'SELECT kampanya_id, urun_id FROM isletme_kampanya_urunleri WHERE kampanya_id IN (' . implode(',', $vitrinIds) . ')'
        )->fetchAll();
        foreach ($links as $link) {
            $kid = 'k' . (int) $link['kampanya_id'];
            if (isset($list[$kid])) {
                $list[$kid]['urunler'][(int) $link['urun_id']] = true;
            }
        }
    }
    $cache[$isletmeId] = array_values($list);
}

function kampanya_indirim_metni(string $tip, float $deger): string
{
    if ($deger <= 0) {
        return '';
    }
    $sayi = rtrim(rtrim(number_format($deger, 2, '.', ''), '0'), '.');
    if ($tip === 'tutar') {
        return $sayi . '₺ indirim';
    }

    return '%' . $sayi . ' indirim';
}

function sepet_fiyatlari_yenile(PDO $pdo): void
{
    $cart = cart();
    $isletmeId = (int) (cart_isletme_id() ?? 0);
    if ($cart === [] || $isletmeId < 1) {
        return;
    }
    urun_fiyatlarini_hazirla($pdo, $isletmeId);
    $ids = [];
    foreach ($cart as $item) {
        $ids[(int) ($item['urun_id'] ?? 0)] = true;
    }
    unset($ids[0]);
    if ($ids === []) {
        return;
    }
    $idList = array_keys($ids);
    $st = $pdo->prepare(
        'SELECT * FROM urunler WHERE isletme_id = ? AND id IN (' . implode(',', array_fill(0, count($idList), '?')) . ')'
    );
    $st->execute(array_merge([$isletmeId], $idList));
    $urunler = [];
    foreach ($st->fetchAll() as $urun) {
        $urunler[(int) $urun['id']] = $urun;
    }
    foreach ($cart as $key => $item) {
        $urun = $urunler[(int) ($item['urun_id'] ?? 0)] ?? null;
        if (!$urun) {
            continue;
        }
        if (!array_key_exists('ekstra', $item) && !empty($item['secenekler'])) {
            continue;
        }
        $ekstra = (float) ($item['ekstra'] ?? 0);
        $cart[$key]['ekstra'] = $ekstra;
        $cart[$key]['liste_fiyat'] = round((float) $urun['fiyat'] + $ekstra, 2);
        $cart[$key]['fiyat'] = round(urun_satis_fiyat($urun) + $ekstra, 2);
    }
    $_SESSION['cart'] = $cart;
}

function sepet_liste_toplam(): float
{
    $toplam = 0.0;
    foreach (cart() as $item) {
        $liste = (float) ($item['liste_fiyat'] ?? $item['fiyat'] ?? 0);
        $toplam += $liste * (int) ($item['adet'] ?? 0);
    }

    return round($toplam, 2);
}

function sepet_kampanya_indirimi(): float
{
    $toplam = 0.0;
    foreach (cart() as $item) {
        $liste = (float) ($item['liste_fiyat'] ?? $item['fiyat'] ?? 0);
        $fiyat = (float) ($item['fiyat'] ?? 0);
        $adet = (int) ($item['adet'] ?? 0);
        if ($liste > $fiyat && $adet > 0) {
            $toplam += ($liste - $fiyat) * $adet;
        }
    }

    return round($toplam, 2);
}

function indirim_fiyati(float $normal, string $tip, float $deger): float
{
    if ($normal <= 0 || $deger <= 0) {
        return $normal;
    }
    if ($tip === 'yuzde') {
        return round($normal * (1 - min(100, $deger) / 100), 2);
    }

    return round(max(0, $normal - $deger), 2);
}

/**
 * Ürünün satış fiyatı. Ürüne özel indirim varsa tüm ürünlere tanımlı indirim o ürüne uygulanmaz.
 */
function urun_satis_fiyat(array $urun): float
{
    $normal = (float) ($urun['fiyat'] ?? 0);
    $adaylar = [$normal];
    $ozelVar = false;
    $kampanya = $urun['kampanya_fiyat'] ?? null;
    if ($kampanya !== null && $kampanya !== '') {
        $kf = (float) $kampanya;
        if ($kf > 0 && $kf < $normal) {
            $adaylar[] = $kf;
            $ozelVar = true;
        }
    }
    $isletmeId = (int) ($urun['isletme_id'] ?? 0);
    $urunId = (int) ($urun['id'] ?? 0);
    $cache = &urun_indirim_onbellek();
    $ozel = [];
    $genel = [];
    foreach ($cache[$isletmeId] ?? [] as $ind) {
        if (($ind['kapsam'] ?? '') === 'secili') {
            if (isset($ind['urunler'][$urunId])) {
                $ozel[] = $ind;
            }
            continue;
        }
        $genel[] = $ind;
    }
    if ($ozel !== []) {
        $ozelVar = true;
    }
    foreach ($ozelVar ? $ozel : $genel as $ind) {
        $fiyat = indirim_fiyati($normal, (string) $ind['tip'], (float) $ind['deger']);
        if ($fiyat < $normal) {
            $adaylar[] = $fiyat;
        }
    }

    return min($adaylar);
}

/**
 * @return array{hepsi:list<string>,urun:array<int,string>}
 */
function vitrin_rozet_haritasi(PDO $pdo, int $isletmeId): array
{
    $bos = ['hepsi' => [], 'urun' => []];
    if ($isletmeId < 1) {
        return $bos;
    }
    ensure_kampanya_plan($pdo);
    $st = $pdo->prepare(
        'SELECT id, badge, kapsam
         FROM isletme_kampanyalar
         WHERE isletme_id = ? AND aktif = 1 AND ' . kampanya_aralik_kosulu() . '
         ORDER BY sira ASC, id ASC'
    );
    $st->execute([$isletmeId]);
    $rows = $st->fetchAll();
    $hepsi = [];
    $secili = [];
    $ids = [];
    foreach ($rows as $row) {
        $badge = trim((string) ($row['badge'] ?? ''));
        if ($badge === '') {
            continue;
        }
        if ((string) $row['kapsam'] === 'secili') {
            $kid = (int) $row['id'];
            $ids[] = $kid;
            $secili[$kid] = $badge;
        } else {
            $hepsi[] = $badge;
        }
    }
    $urun = [];
    if ($ids !== []) {
        $links = $pdo->query(
            'SELECT kampanya_id, urun_id FROM isletme_kampanya_urunleri WHERE kampanya_id IN (' . implode(',', $ids) . ')'
        )->fetchAll();
        foreach ($links as $link) {
            $kid = (int) $link['kampanya_id'];
            $uid = (int) $link['urun_id'];
            if (isset($secili[$kid]) && !isset($urun[$uid])) {
                $urun[$uid] = $secili[$kid];
            }
        }
    }

    return ['hepsi' => $hepsi, 'urun' => $urun];
}

function vitrin_urun_rozeti(array $harita, int $urunId): string
{
    $ozel = trim((string) ($harita['urun'][$urunId] ?? ''));
    if ($ozel !== '') {
        return $ozel;
    }
    $hepsi = $harita['hepsi'] ?? [];

    return trim((string) ($hepsi[0] ?? ''));
}

function aktif_kupon(): ?array
{
    $k = $_SESSION['aktif_kupon'] ?? null;
    return is_array($k) ? $k : null;
}

function aktif_kupon_temizle(): void
{
    unset($_SESSION['aktif_kupon']);
}

function normalize_phone(string $phone): string
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if (str_starts_with($digits, '90') && strlen($digits) === 12) {
        $digits = '0' . substr($digits, 2);
    }
    if (strlen($digits) === 10 && str_starts_with($digits, '5')) {
        $digits = '0' . $digits;
    }
    return $digits;
}

function is_valid_tr_phone(string $phone): bool
{
    $digits = normalize_phone($phone);
    return (bool) preg_match('/^05\d{9}$/', $digits);
}

function is_valid_email_address(string $email): bool
{
    return (bool) filter_var(trim($email), FILTER_VALIDATE_EMAIL);
}

function phone_placeholder_email(string $phone): string
{
    $digits = normalize_phone($phone);
    return 'tel_' . $digits . '@phone.hizligelio.local';
}

function ensure_kullanici_telefon_unique(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $rows = $pdo->query(
        "SELECT id, telefon FROM kullanicilar WHERE telefon IS NOT NULL AND telefon <> ''"
    )->fetchAll();
    $update = $pdo->prepare('UPDATE kullanicilar SET telefon = ? WHERE id = ?');
    foreach ($rows as $row) {
        $norm = normalize_phone((string) $row['telefon']);
        if (!is_valid_tr_phone($norm) || $norm === (string) $row['telefon']) {
            continue;
        }
        $update->execute([$norm, (int) $row['id']]);
    }

    $idx = $pdo->query("SHOW INDEX FROM kullanicilar WHERE Key_name = 'uniq_kullanici_telefon'")->fetch();
    if ($idx) {
        return;
    }
    try {
        $pdo->exec('ALTER TABLE kullanicilar ADD UNIQUE KEY uniq_kullanici_telefon (telefon)');
    } catch (Throwable $e) {
        // Aynı telefon birden fazla satırdaysa indeks eklenmez; kayıt kontrolü yine de çalışır.
    }
}

function cart_belongs_to_isletme(int $isletmeId): bool
{
    $current = cart_isletme_id();
    if ($current === null || !cart()) {
        return true;
    }
    return $current === $isletmeId;
}

function cart_count(): int
{
    $count = 0;
    foreach (cart() as $item) {
        $count += (int) $item['adet'];
    }
    return $count;
}

function cart_total(): float
{
    $total = 0.0;
    foreach (cart() as $item) {
        $total += (float) $item['fiyat'] * (int) $item['adet'];
    }
    return $total;
}

function durum_label(string $durum): string
{
    return match ($durum) {
        'beklemede', 'hazirlaniyor' => 'Hazırlanıyor',
        'yolda' => 'Yolda',
        'teslim' => 'Teslim edildi',
        'iptal' => 'İptal',
        default => $durum,
    };
}

/** @return list<string> */
function siparis_durumlari(): array
{
    return ['hazirlaniyor', 'yolda', 'teslim', 'iptal'];
}

function siparis_aktif_mi(string $durum): bool
{
    return in_array($durum, ['beklemede', 'hazirlaniyor', 'yolda'], true);
}

/**
 * Listedeki kaydı bir üst/alta taşıyıp sira alanını 1..n yeniden yazar.
 *
 * @param list<int|string> $orderedIds Mevcut görünen sıra
 */
function crm_tasi_sira(PDO $pdo, string $table, array $orderedIds, int $id, string $yon, ?int $isletmeId = null): bool
{
    if (!in_array($table, ['urunler', 'kategoriler'], true)) {
        return false;
    }

    $ids = [];
    foreach ($orderedIds as $rowId) {
        $ids[] = (int) $rowId;
    }
    $idx = array_search($id, $ids, true);
    if ($idx === false) {
        return false;
    }

    $swap = $yon === 'yukari' ? $idx - 1 : $idx + 1;
    if ($swap < 0 || $swap >= count($ids)) {
        return false;
    }

    [$ids[$idx], $ids[$swap]] = [$ids[$swap], $ids[$idx]];

    if ($table === 'urunler') {
        if ($isletmeId === null || $isletmeId < 1) {
            return false;
        }
        $upd = $pdo->prepare('UPDATE urunler SET sira = ? WHERE id = ? AND isletme_id = ?');
        foreach ($ids as $i => $rowId) {
            $upd->execute([$i + 1, $rowId, $isletmeId]);
        }
        return true;
    }

    $upd = $pdo->prepare('UPDATE kategoriler SET sira = ? WHERE id = ?');
    foreach ($ids as $i => $rowId) {
        $upd->execute([$i + 1, $rowId]);
    }
    return true;
}

function stars_html(float $avg, int $count = 0, string $variant = 'full'): string
{
    if ($variant === 'compact') {
        if ($avg <= 0 && $count < 1) {
            return '<span class="rating-badge rating-badge--new"><span class="rating-badge__star" aria-hidden="true">★</span><span class="rating-badge__text">Yeni</span></span>';
        }
        $score = number_format(max(0, $avg), 1, '.', '');
        $countLabel = $count >= 500 ? '500+' : (string) max(0, $count);
        return '<span class="rating-badge" aria-label="' . e($score) . ' puan, ' . e($countLabel) . ' değerlendirme">'
            . '<span class="rating-badge__star" aria-hidden="true">★</span>'
            . '<strong class="rating-badge__score">' . e($score) . '</strong>'
            . ($count > 0 ? '<span class="rating-badge__count">(' . e($countLabel) . ')</span>' : '')
            . '</span>';
    }

    $full = (int) floor($avg);
    $half = ($avg - $full) >= 0.5 ? 1 : 0;
    $empty = 5 - $full - $half;
    $html = '<span class="stars" aria-label="' . e(number_format($avg, 1, ',', '.')) . ' yıldız">';
    $html .= str_repeat('<span class="star star-full">★</span>', $full);
    if ($half) {
        $html .= '<span class="star star-half">★</span>';
    }
    $html .= str_repeat('<span class="star star-empty">★</span>', max(0, $empty));
    if ($count > 0) {
        $html .= '<span class="stars__meta">' . e(number_format($avg, 1, ',', '.')) . ' (' . $count . ')</span>';
    } elseif ($avg <= 0) {
        $html .= '<span class="stars__meta">Yeni</span>';
    }
    $html .= '</span>';
    return $html;
}

function current_isletme_id(PDO $pdo): ?int
{
    $user = current_user();
    if (!$user || ($user['rol'] ?? '') !== 'isletme') {
        return null;
    }
    $stmt = $pdo->prepare('SELECT id FROM isletmeler WHERE kullanici_id = ? LIMIT 1');
    $stmt->execute([(int) $user['id']]);
    $id = $stmt->fetchColumn();
    return $id ? (int) $id : null;
}

function vitrin_onizleme_id(): int
{
    return (int) ($_SESSION['vitrin_onizleme_isletme_id'] ?? 0);
}

function vitrin_onizleme_aktif(?int $isletmeId = null): bool
{
    $sid = vitrin_onizleme_id();
    if ($sid < 1) {
        return false;
    }
    if ($isletmeId !== null && $isletmeId > 0 && $sid !== $isletmeId) {
        return false;
    }
    return true;
}

function vitrin_onizleme_baslat(int $isletmeId): void
{
    $_SESSION['vitrin_onizleme_isletme_id'] = $isletmeId;
}

function vitrin_onizleme_bitir(): void
{
    unset($_SESSION['vitrin_onizleme_isletme_id']);
}

function yonetim_site_onizlemesi(): bool
{
    return !empty($_SESSION['yonetim_site_onizleme']);
}

function yonetim_site_onizleme_baslat(): void
{
    $_SESSION['yonetim_site_onizleme'] = 1;
}

function yonetim_site_onizleme_bitir(): void
{
    unset($_SESSION['yonetim_site_onizleme']);
}

function settings_redirect(string $returnTo, string $tab = 'profil', ?string $flashType = null, ?string $flashMessage = null): never
{
    if ($flashType !== null && $flashMessage !== null) {
        flash($flashType, $flashMessage);
    }
    $sep = str_contains($returnTo, '?') ? '&' : '?';
    redirect($returnTo . $sep . 'settings=1&settings_tab=' . rawurlencode($tab));
}

/**
 * @return list<array<string,mixed>>
 */
function musteri_adresler(PDO $pdo, int $musteriId): array
{
    $stmt = $pdo->prepare(
        'SELECT * FROM musteri_adresler
         WHERE musteri_id = ?
         ORDER BY varsayilan DESC, id ASC'
    );
    $stmt->execute([$musteriId]);
    return $stmt->fetchAll();
}

function musteri_varsayilan_adres(PDO $pdo, int $musteriId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT * FROM musteri_adresler
         WHERE musteri_id = ?
         ORDER BY varsayilan DESC, id ASC
         LIMIT 1'
    );
    $stmt->execute([$musteriId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function sync_musteri_varsayilan_adres(PDO $pdo, int $musteriId, ?array $adres = null): void
{
    if ($adres === null) {
        $adres = musteri_varsayilan_adres($pdo, $musteriId);
    }

    $upd = $pdo->prepare(
        'UPDATE kullanicilar SET adres = ?, il = ?, ilce = ?, mahalle = ? WHERE id = ?'
    );
    $upd->execute([
        $adres['adres_detay'] ?? null,
        $adres['il'] ?? null,
        $adres['ilce'] ?? null,
        $adres['mahalle'] ?? null,
        $musteriId,
    ]);

    if (!empty($_SESSION['user']) && (int) ($_SESSION['user']['id'] ?? 0) === $musteriId) {
        $_SESSION['user']['adres'] = $adres['adres_detay'] ?? null;
        $_SESSION['user']['il'] = $adres['il'] ?? null;
        $_SESSION['user']['ilce'] = $adres['ilce'] ?? null;
        $_SESSION['user']['mahalle'] = $adres['mahalle'] ?? null;
    }
}

function set_musteri_varsayilan_adres(PDO $pdo, int $musteriId, int $adresId): bool
{
    $check = $pdo->prepare('SELECT * FROM musteri_adresler WHERE id = ? AND musteri_id = ? LIMIT 1');
    $check->execute([$adresId, $musteriId]);
    $adres = $check->fetch();
    if (!$adres) {
        return false;
    }

    $pdo->prepare('UPDATE musteri_adresler SET varsayilan = 0 WHERE musteri_id = ?')->execute([$musteriId]);
    $pdo->prepare('UPDATE musteri_adresler SET varsayilan = 1 WHERE id = ? AND musteri_id = ?')->execute([$adresId, $musteriId]);
    sync_musteri_varsayilan_adres($pdo, $musteriId, $adres);
    return true;
}

/**
 * @return list<array<string,mixed>>
 */
function musteri_kartlar(PDO $pdo, int $musteriId): array
{
    $stmt = $pdo->prepare(
        'SELECT * FROM musteri_kartlar WHERE musteri_id = ? ORDER BY id DESC'
    );
    $stmt->execute([$musteriId]);
    return $stmt->fetchAll();
}

function normalize_card_number(string $number): string
{
    return preg_replace('/\D+/', '', $number) ?? '';
}

function detect_card_brand(string $digits): string
{
    if (str_starts_with($digits, '4')) {
        return 'visa';
    }
    $two = (int) substr($digits, 0, 2);
    if ($two >= 51 && $two <= 55) {
        return 'mastercard';
    }
    if (str_starts_with($digits, '34') || str_starts_with($digits, '37')) {
        return 'amex';
    }
    if (str_starts_with($digits, '9792') || str_starts_with($digits, '65')) {
        return 'troy';
    }
    return 'kart';
}

function card_brand_label(string $marka): string
{
    return match (strtolower($marka)) {
        'visa' => 'Visa',
        'mastercard' => 'Mastercard',
        'amex' => 'Amex',
        'troy' => 'Troy',
        default => 'Kart',
    };
}

function odeme_yontemi_label(string $yontem): string
{
    return match ($yontem) {
        'nakit' => 'Nakit',
        'kapida_pos' => 'Kapıda POS',
        'kart', 'kredi_karti' => 'Kredi Kartı',
        default => ucfirst($yontem),
    };
}

function muhasebe_platform_kurye_mi(array $siparis): bool
{
    $modu = (string) ($siparis['teslimat_modu'] ?? '');
    if ($modu === 'kendi') {
        return false;
    }
    if ($modu === 'platform') {
        return true;
    }
    return !empty($siparis['kurye_cagrildi_at']);
}

function muhasebe_online_odeme_mi(array $siparis): bool
{
    $y = (string) ($siparis['odeme_yontemi'] ?? '');
    return in_array($y, ['kart', 'kredi_karti'], true);
}

/**
 * Sipariş tutarının platform / işletme paylaşımı.
 *
 * @return array{
 *   toplam:float,
 *   komisyon:float,
 *   odeme:float,
 *   kurye:float,
 *   platform:float,
 *   isletmeye:float,
 *   online:bool,
 *   platform_kurye:bool
 * }
 */
function muhasebe_siparis_paylasim(
    array $siparis,
    float $komisyonOran,
    float $odemeOran,
    float $kuryeUcret
): array {
    $toplam = round((float) ($siparis['toplam'] ?? 0), 2);
    $online = muhasebe_online_odeme_mi($siparis);
    $platformKurye = muhasebe_platform_kurye_mi($siparis);
    $komisyon = round($toplam * $komisyonOran, 2);
    $odeme = ($online && $odemeOran > 0) ? round($toplam * $odemeOran, 2) : 0.0;
    $kurye = ($platformKurye && $kuryeUcret > 0) ? round($kuryeUcret, 2) : 0.0;
    $platform = round($komisyon + $odeme + $kurye, 2);

    return [
        'toplam' => $toplam,
        'komisyon' => $komisyon,
        'odeme' => $odeme,
        'kurye' => $kurye,
        'platform' => $platform,
        'isletmeye' => max(0.0, round($toplam - $platform, 2)),
        'online' => $online,
        'platform_kurye' => $platformKurye,
    ];
}

/**
 * @param list<array<string,mixed>> $siparisler
 * @return array{
 *   kart_adet:int,
 *   kart_ciro:float,
 *   kart_komisyon:float,
 *   kart_odeme:float,
 *   kart_kurye:float,
 *   kart_platform:float,
 *   kart_isletmeye:float,
 *   nakit_adet:int,
 *   nakit_ciro:float
 * }
 */
function muhasebe_siparis_paylasim_ozet(
    array $siparisler,
    float $komisyonOran,
    float $odemeOran,
    float $kuryeUcret
): array {
    $out = [
        'kart_adet' => 0,
        'kart_ciro' => 0.0,
        'kart_komisyon' => 0.0,
        'kart_odeme' => 0.0,
        'kart_kurye' => 0.0,
        'kart_platform' => 0.0,
        'kart_isletmeye' => 0.0,
        'nakit_adet' => 0,
        'nakit_ciro' => 0.0,
    ];

    foreach ($siparisler as $s) {
        $p = muhasebe_siparis_paylasim($s, $komisyonOran, $odemeOran, $kuryeUcret);
        if ($p['online']) {
            $out['kart_adet']++;
            $out['kart_ciro'] += $p['toplam'];
            $out['kart_komisyon'] += $p['komisyon'];
            $out['kart_odeme'] += $p['odeme'];
            $out['kart_kurye'] += $p['kurye'];
            $out['kart_platform'] += $p['platform'];
            $out['kart_isletmeye'] += $p['isletmeye'];
        } else {
            $out['nakit_adet']++;
            $out['nakit_ciro'] += $p['toplam'];
        }
    }

    foreach (['kart_ciro', 'kart_komisyon', 'kart_odeme', 'kart_kurye', 'kart_platform', 'kart_isletmeye', 'nakit_ciro'] as $k) {
        $out[$k] = round((float) $out[$k], 2);
    }

    return $out;
}

/**
 * @param list<array<string,mixed>> $siparisler
 * @return array{kalemler:list<array<string,mixed>>,kurye:float,odeme:float,komisyon:float,toplam_gider:float,gelir:float}
 */
function muhasebe_siparis_ozet(array $siparisler, float $komisyonOran, float $odemeOran, float $kuryeUcret): array
{
    $kalemler = [];
    $kuryeToplam = 0.0;
    $odemeToplam = 0.0;
    $komisyonToplam = 0.0;
    $gelir = 0.0;

    foreach ($siparisler as $s) {
        $id = (int) $s['id'];
        $toplam = (float) $s['toplam'];
        $tarih = date('Y-m-d', strtotime((string) ($s['teslim_tarihi'] ?? $s['created_at'])));
        $komisyon = round($toplam * $komisyonOran, 2);
        $gelir += $toplam;

        $kalemler[] = [
            'tip' => 'gelir',
            'kategori' => 'Sipariş geliri',
            'aciklama' => 'Tamamlanan sipariş #' . $id,
            'tutar' => $toplam,
            'tarih' => $tarih,
            'siparis_id' => $id,
        ];

        if (muhasebe_platform_kurye_mi($s) && $kuryeUcret > 0) {
            $kurye = round($kuryeUcret, 2);
            $kuryeToplam += $kurye;
            $kalemler[] = [
                'tip' => 'gider',
                'kategori' => 'Kurye ücreti',
                'aciklama' => 'Sipariş #' . $id . ' · Platform kurye (KuryeGO)',
                'tutar' => $kurye,
                'tarih' => $tarih,
                'siparis_id' => $id,
            ];
        }

        if (muhasebe_online_odeme_mi($s) && $odemeOran > 0) {
            $odeme = round($toplam * $odemeOran, 2);
            $odemeToplam += $odeme;
            $kalemler[] = [
                'tip' => 'gider',
                'kategori' => 'Ödeme altyapısı kesintisi',
                'aciklama' => 'Sipariş #' . $id . ' · Online kart · %' . rtrim(rtrim(number_format($odemeOran * 100, 2, '.', ''), '0'), '.'),
                'tutar' => $odeme,
                'tarih' => $tarih,
                'siparis_id' => $id,
            ];
        }

        $komisyonToplam += $komisyon;
        $kalemler[] = [
            'tip' => 'gider',
            'kategori' => 'HızlıGelio komisyonu',
            'aciklama' => 'Sipariş #' . $id . ' · %' . rtrim(rtrim(number_format($komisyonOran * 100, 2, '.', ''), '0'), '.'),
            'tutar' => $komisyon,
            'tarih' => $tarih,
            'siparis_id' => $id,
        ];
    }

    return [
        'kalemler' => $kalemler,
        'kurye' => $kuryeToplam,
        'odeme' => $odemeToplam,
        'komisyon' => $komisyonToplam,
        'toplam_gider' => $kuryeToplam + $odemeToplam + $komisyonToplam,
        'gelir' => $gelir,
    ];
}

/**
 * @return array{kesinti:float,odenen:float,bekleyen:float,kalan:float,ozet:array<string,mixed>}
 */
function isletme_platform_borc(PDO $pdo, int $isletmeId, float $komisyonOran, float $odemeOran, float $kuryeUcret): array
{
    $stmt = $pdo->prepare(
        "SELECT id, toplam, created_at, updated_at, teslimat_modu, kurye_cagrildi_at, odeme_yontemi,
                COALESCE(updated_at, created_at) AS teslim_tarihi
         FROM siparisler
         WHERE isletme_id = ? AND durum = 'teslim'"
    );
    $stmt->execute([$isletmeId]);
    $tumSiparisler = $stmt->fetchAll();

    // Online kartta kesintiler kaynakta düşülür (işletmeye verilecek net); borç yalnızca
    // nakit / kapıda POS tahsilatlı siparişlerin platform payıdır.
    $borcSiparisler = [];
    foreach ($tumSiparisler as $s) {
        if (!muhasebe_online_odeme_mi($s)) {
            $borcSiparisler[] = $s;
        }
    }
    $ozet = muhasebe_siparis_ozet($borcSiparisler, $komisyonOran, $odemeOran, $kuryeUcret);
    $kesinti = round((float) $ozet['toplam_gider'], 2);

    $odenenStmt = $pdo->prepare(
        "SELECT COALESCE(SUM(tutar), 0) FROM isletme_borc_odemeleri
         WHERE isletme_id = ? AND durum = 'onaylandi'"
    );
    $odenenStmt->execute([$isletmeId]);
    $odenen = round((float) $odenenStmt->fetchColumn(), 2);

    $bekleyenStmt = $pdo->prepare(
        "SELECT COALESCE(SUM(tutar), 0) FROM isletme_borc_odemeleri
         WHERE isletme_id = ? AND durum = 'beklemede'"
    );
    $bekleyenStmt->execute([$isletmeId]);
    $bekleyen = round((float) $bekleyenStmt->fetchColumn(), 2);

    return [
        'kesinti' => $kesinti,
        'odenen' => $odenen,
        'bekleyen' => $bekleyen,
        'kalan' => max(0, round($kesinti - $odenen, 2)),
        'ozet' => $ozet,
    ];
}

/**
 * Yönetim: işletmelerden alınacak platform borçları.
 *
 * @return array{
 *   toplam_alinacak:float,
 *   toplam_bekleyen:float,
 *   isletme_adet:int,
 *   satirlar:list<array<string,mixed>>
 * }
 */
function yonetim_alinacak_odemeler(PDO $pdo): array
{
    $defaultKomisyon = (float) app_config('muhasebe.komisyon_orani', 0.10);
    $defaultOdeme = (float) app_config('muhasebe.odeme_kesinti_orani', 0.025);
    $defaultKurye = (float) app_config('muhasebe.kurye_ucreti', 29.90);

    $isletmeler = $pdo->query(
        'SELECT id, isletme_adi, durum, komisyon_orani, odeme_kesinti_orani, kurye_ucreti
         FROM isletmeler
         ORDER BY isletme_adi ASC'
    )->fetchAll();

    $satirlar = [];
    $toplamAlinacak = 0.0;
    $toplamBekleyen = 0.0;

    foreach ($isletmeler as $row) {
        $id = (int) $row['id'];
        $komisyon = (float) ($row['komisyon_orani'] ?? $defaultKomisyon);
        $odeme = (float) ($row['odeme_kesinti_orani'] ?? $defaultOdeme);
        $kurye = (float) ($row['kurye_ucreti'] ?? $defaultKurye);
        $borc = isletme_platform_borc($pdo, $id, $komisyon, $odeme, $kurye);

        $kalan = (float) $borc['kalan'];
        $bekleyen = (float) $borc['bekleyen'];
        if ($kalan <= 0.001 && $bekleyen <= 0.001) {
            continue;
        }

        $ozet = $borc['ozet'];
        $satirlar[] = [
            'id' => $id,
            'isletme_adi' => (string) $row['isletme_adi'],
            'durum' => (string) $row['durum'],
            'kesinti' => (float) $borc['kesinti'],
            'odenen' => (float) $borc['odenen'],
            'bekleyen' => $bekleyen,
            'kalan' => $kalan,
            'komisyon' => (float) $ozet['komisyon'],
            'odeme_kesinti' => (float) $ozet['odeme'],
            'kurye' => (float) $ozet['kurye'],
        ];
        $toplamAlinacak += $kalan;
        $toplamBekleyen += $bekleyen;
    }

    usort($satirlar, static function (array $a, array $b): int {
        return $b['kalan'] <=> $a['kalan'];
    });

    return [
        'toplam_alinacak' => round($toplamAlinacak, 2),
        'toplam_bekleyen' => round($toplamBekleyen, 2),
        'isletme_adet' => count($satirlar),
        'satirlar' => $satirlar,
    ];
}

/**
 * Online kredi kartı ile ödenen teslim siparişler — işletmeye aktarılacak tutar.
 *
 * @return array{
 *   toplam_musteri:float,
 *   toplam_komisyon:float,
 *   toplam_odeme:float,
 *   toplam_kurye:float,
 *   toplam_platform:float,
 *   toplam_isletmeye:float,
 *   siparis_adet:int,
 *   satirlar:list<array<string,mixed>>,
 *   isletmeler:list<array<string,mixed>>
 * }
 */
function yonetim_kart_isletmeye_odenecek(PDO $pdo, ?string $bas = null, ?string $bit = null, ?int $isletmeId = null): array
{
    $defaultKomisyon = (float) app_config('muhasebe.komisyon_orani', 0.10);
    $defaultOdeme = (float) app_config('muhasebe.odeme_kesinti_orani', 0.025);
    $defaultKurye = (float) app_config('muhasebe.kurye_ucreti', 29.90);

    $sql = "SELECT s.id, s.toplam, s.created_at, s.updated_at, s.teslimat_modu, s.kurye_cagrildi_at, s.odeme_yontemi,
                   s.isletme_id, i.isletme_adi, i.komisyon_orani, i.odeme_kesinti_orani, i.kurye_ucreti,
                   COALESCE(s.updated_at, s.created_at) AS teslim_tarihi
            FROM siparisler s
            JOIN isletmeler i ON i.id = s.isletme_id
            WHERE s.durum = 'teslim'
              AND s.odeme_yontemi IN ('kart', 'kredi_karti')";
    $params = [];
    if ($isletmeId !== null && $isletmeId > 0) {
        $sql .= ' AND s.isletme_id = ?';
        $params[] = $isletmeId;
    }
    if ($bas !== null && $bit !== null) {
        $sql .= ' AND DATE(COALESCE(s.updated_at, s.created_at)) BETWEEN ? AND ?';
        $params[] = $bas;
        $params[] = $bit;
    }
    $sql .= ' ORDER BY COALESCE(s.updated_at, s.created_at) DESC, s.id DESC';
    if ($isletmeId === null) {
        $sql .= ' LIMIT 500';
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $satirlar = [];
    $byIsletme = [];
    $toplamMusteri = 0.0;
    $toplamKomisyon = 0.0;
    $toplamOdeme = 0.0;
    $toplamKurye = 0.0;
    $toplamPlatform = 0.0;
    $toplamIsletmeye = 0.0;

    foreach ($rows as $row) {
        $iid = (int) $row['isletme_id'];
        $komisyonOran = (float) ($row['komisyon_orani'] ?? $defaultKomisyon);
        $odemeOran = (float) ($row['odeme_kesinti_orani'] ?? $defaultOdeme);
        $kuryeUcret = (float) ($row['kurye_ucreti'] ?? $defaultKurye);
        $p = muhasebe_siparis_paylasim($row, $komisyonOran, $odemeOran, $kuryeUcret);

        $satirlar[] = [
            'siparis_id' => (int) $row['id'],
            'isletme_id' => $iid,
            'isletme_adi' => (string) $row['isletme_adi'],
            'tarih' => date('Y-m-d H:i', strtotime((string) $row['teslim_tarihi'])),
            'musteri' => $p['toplam'],
            'komisyon' => $p['komisyon'],
            'odeme' => $p['odeme'],
            'kurye' => $p['kurye'],
            'platform' => $p['platform'],
            'isletmeye' => $p['isletmeye'],
            'platform_kurye' => $p['platform_kurye'],
        ];

        if (!isset($byIsletme[$iid])) {
            $byIsletme[$iid] = [
                'id' => $iid,
                'isletme_adi' => (string) $row['isletme_adi'],
                'siparis_adet' => 0,
                'musteri' => 0.0,
                'komisyon' => 0.0,
                'odeme' => 0.0,
                'kurye' => 0.0,
                'platform' => 0.0,
                'isletmeye' => 0.0,
            ];
        }
        $byIsletme[$iid]['siparis_adet']++;
        $byIsletme[$iid]['musteri'] += $p['toplam'];
        $byIsletme[$iid]['komisyon'] += $p['komisyon'];
        $byIsletme[$iid]['odeme'] += $p['odeme'];
        $byIsletme[$iid]['kurye'] += $p['kurye'];
        $byIsletme[$iid]['platform'] += $p['platform'];
        $byIsletme[$iid]['isletmeye'] += $p['isletmeye'];

        $toplamMusteri += $p['toplam'];
        $toplamKomisyon += $p['komisyon'];
        $toplamOdeme += $p['odeme'];
        $toplamKurye += $p['kurye'];
        $toplamPlatform += $p['platform'];
        $toplamIsletmeye += $p['isletmeye'];
    }

    $isletmeler = array_values($byIsletme);
    foreach ($isletmeler as &$g) {
        foreach (['musteri', 'komisyon', 'odeme', 'kurye', 'platform', 'isletmeye'] as $k) {
            $g[$k] = round((float) $g[$k], 2);
        }
    }
    unset($g);
    usort($isletmeler, static function (array $a, array $b): int {
        return $b['isletmeye'] <=> $a['isletmeye'];
    });

    return [
        'toplam_musteri' => round($toplamMusteri, 2),
        'toplam_komisyon' => round($toplamKomisyon, 2),
        'toplam_odeme' => round($toplamOdeme, 2),
        'toplam_kurye' => round($toplamKurye, 2),
        'toplam_platform' => round($toplamPlatform, 2),
        'toplam_isletmeye' => round($toplamIsletmeye, 2),
        'siparis_adet' => count($satirlar),
        'satirlar' => $satirlar,
        'isletmeler' => $isletmeler,
    ];
}

function siparis_iletisim_konulari(): array
{
    return [
        'gecikme' => ['label' => 'Siparişim gecikti', 'kanal' => 'offline'],
        'eksik' => ['label' => 'Eksik ürün var', 'kanal' => 'offline'],
        'yanlis' => ['label' => 'Yanlış ürün var', 'kanal' => 'offline'],
        'adres' => ['label' => 'Adres veya teslimat sorunu', 'kanal' => 'offline'],
        'odeme' => ['label' => 'Ödeme veya indirim sorunu', 'kanal' => 'offline'],
        'iptal' => ['label' => 'Siparişi iptal etmek istiyorum', 'kanal' => 'offline'],
        'diger' => ['label' => 'Farklı bir durum', 'kanal' => 'restoran'],
    ];
}

function siparis_teslim_iletisim_kalan(array $siparis, int $sure = 300): int
{
    if ((string) ($siparis['durum'] ?? '') !== 'teslim') {
        return 0;
    }
    $raw = trim((string) ($siparis['kurye_teslim_at'] ?? ''));
    if ($raw === '') {
        $raw = trim((string) ($siparis['updated_at'] ?? ''));
    }
    $ts = $raw !== '' ? strtotime($raw) : false;
    if ($ts === false) {
        return 0;
    }
    return max(0, $sure - (time() - $ts));
}

function ensure_siparis_iletisim_table(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS siparis_iletisim (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            siparis_id INT UNSIGNED NOT NULL,
            musteri_id INT UNSIGNED NOT NULL,
            konu VARCHAR(40) NOT NULL,
            notlar VARCHAR(400) DEFAULT NULL,
            kanal ENUM('offline','restoran') NOT NULL DEFAULT 'offline',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_siparis_iletisim (siparis_id, created_at),
            CONSTRAINT fk_si_siparis FOREIGN KEY (siparis_id) REFERENCES siparisler(id) ON DELETE CASCADE,
            CONSTRAINT fk_si_musteri FOREIGN KEY (musteri_id) REFERENCES kullanicilar(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $done = true;
}

function ensure_siparis_iptal_gerekce_column(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    try {
        $cols = $pdo->query('SHOW COLUMNS FROM siparisler')->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('iptal_gerekce', $cols, true)) {
            $pdo->exec(
                'ALTER TABLE siparisler
                 ADD COLUMN iptal_gerekce VARCHAR(500) NULL DEFAULT NULL AFTER notlar'
            );
        }
    } catch (Throwable $e) {
        // Kolon yoksa sonraki istekte tekrar dener.
    }
    $done = true;
}

function ensure_isletme_odeme_aktarimlari_table(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS isletme_odeme_aktarimlari (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            isletme_id INT UNSIGNED NOT NULL,
            tutar DECIMAL(12,2) NOT NULL,
            yontem VARCHAR(40) NOT NULL DEFAULT 'havale_eft',
            referans VARCHAR(120) DEFAULT NULL,
            notlar VARCHAR(255) DEFAULT NULL,
            durum ENUM('beklemede', 'onaylandi', 'reddedildi') NOT NULL DEFAULT 'onaylandi',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_aktarim_isletme (isletme_id, created_at),
            KEY idx_aktarim_durum (isletme_id, durum),
            CONSTRAINT fk_aktarim_isletme FOREIGN KEY (isletme_id) REFERENCES isletmeler(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $done = true;
}

/**
 * İşletme harita / Maps linki kolonu.
 */
function ensure_isletme_harita_link_column(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    try {
        $cols = $pdo->query('SHOW COLUMNS FROM isletmeler')->fetchAll();
        $has = false;
        foreach ($cols as $col) {
            if (strtolower((string) ($col['Field'] ?? '')) === 'harita_link') {
                $has = true;
                break;
            }
        }
        if (!$has) {
            $pdo->exec(
                'ALTER TABLE isletmeler
                 ADD COLUMN harita_link VARCHAR(500) NULL DEFAULT NULL AFTER adres'
            );
        }
    } catch (Throwable) {
        // tablo yoksa sessiz geç
    }
    $done = true;
}

/**
 * Çalışma saatleri + geçici kapalı kolonları.
 */
function ensure_isletme_calisma_columns(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    try {
        $cols = $pdo->query('SHOW COLUMNS FROM isletmeler')->fetchAll();
        $fields = [];
        foreach ($cols as $col) {
            $fields[strtolower((string) ($col['Field'] ?? ''))] = true;
        }
        if (!isset($fields['calisma_saatleri'])) {
            $pdo->exec(
                'ALTER TABLE isletmeler
                 ADD COLUMN calisma_saatleri JSON NULL DEFAULT NULL AFTER aciklama'
            );
        }
        if (!isset($fields['manuel_kapali'])) {
            $pdo->exec(
                'ALTER TABLE isletmeler
                 ADD COLUMN manuel_kapali TINYINT(1) NOT NULL DEFAULT 0 AFTER calisma_saatleri'
            );
        }
    } catch (Throwable) {
        // tablo yoksa sessiz geç
    }
    $done = true;
}

/**
 * ISO gün numarası (1=Pzt … 7=Paz) => Türkçe ad.
 *
 * @return array<int, string>
 */
function isletme_gun_adlari(): array
{
    return [
        1 => 'Pazartesi',
        2 => 'Salı',
        3 => 'Çarşamba',
        4 => 'Perşembe',
        5 => 'Cuma',
        6 => 'Cumartesi',
        7 => 'Pazar',
    ];
}

/**
 * Varsayılan çalışma saatleri (Pzt–Paz 09:00–22:00).
 *
 * @return array<int, array{kapali:bool,acilis:string,kapanis:string}>
 */
function isletme_calisma_saatleri_varsayilan(): array
{
    $out = [];
    for ($d = 1; $d <= 7; $d++) {
        $out[$d] = [
            'kapali' => false,
            'acilis' => '09:00',
            'kapanis' => '22:00',
        ];
    }

    return $out;
}

/**
 * JSON / dizi çalışma saatlerini normalize et.
 *
 * @param mixed $raw
 * @return array<int, array{kapali:bool,acilis:string,kapanis:string}>|null
 */
function isletme_calisma_saatleri_parse(mixed $raw): ?array
{
    if ($raw === null || $raw === '') {
        return null;
    }
    if (is_string($raw)) {
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return null;
        }
        $raw = $decoded;
    }
    if (!is_array($raw)) {
        return null;
    }

    $out = [];
    $hasAny = false;
    for ($d = 1; $d <= 7; $d++) {
        $row = $raw[(string) $d] ?? $raw[$d] ?? null;
        if (!is_array($row)) {
            $out[$d] = [
                'kapali' => true,
                'acilis' => '09:00',
                'kapanis' => '22:00',
            ];
            continue;
        }
        $hasAny = true;
        $kapali = !empty($row['kapali']) || !empty($row['closed']);
        $acilis = isletme_saat_normalize((string) ($row['acilis'] ?? $row['open'] ?? '09:00'));
        $kapanis = isletme_saat_normalize((string) ($row['kapanis'] ?? $row['close'] ?? '22:00'));
        $out[$d] = [
            'kapali' => $kapali,
            'acilis' => $acilis ?? '09:00',
            'kapanis' => $kapanis ?? '22:00',
        ];
    }

    return $hasAny ? $out : null;
}

function isletme_saat_normalize(string $raw): ?string
{
    $raw = trim($raw);
    if ($raw === '') {
        return null;
    }
    if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $raw, $m)) {
        return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
    }
    if (preg_match('/^([01]?\d|2[0-3])$/', $raw, $m)) {
        return sprintf('%02d:00', (int) $m[1]);
    }

    return null;
}

/**
 * POST alanlarından çalışma saatleri dizisi üret.
 *
 * @param array<string, mixed> $post
 * @return array{ok:bool,saatler:?array<int, array{kapali:bool,acilis:string,kapanis:string}>,hata:?string}
 */
function isletme_calisma_saatleri_from_post(array $post): array
{
    $gunler = $post['calisma'] ?? null;
    if (!is_array($gunler)) {
        return ['ok' => false, 'saatler' => null, 'hata' => 'Çalışma saatleri eksik.'];
    }

    $out = [];
    $enAzBirAcik = false;
    for ($d = 1; $d <= 7; $d++) {
        $row = $gunler[(string) $d] ?? $gunler[$d] ?? [];
        if (!is_array($row)) {
            $row = [];
        }
        // Checkbox yoksa gün kapalı
        $kapali = empty($row['acik']) || !empty($row['kapali']);
        $acilis = isletme_saat_normalize((string) ($row['acilis'] ?? '09:00'));
        $kapanis = isletme_saat_normalize((string) ($row['kapanis'] ?? '22:00'));
        if ($acilis === null || $kapanis === null) {
            return [
                'ok' => false,
                'saatler' => null,
                'hata' => isletme_gun_adlari()[$d] . ' için saat formatı geçersiz (SS:DD).',
            ];
        }
        if (!$kapali) {
            $enAzBirAcik = true;
            if ($acilis === $kapanis) {
                return [
                    'ok' => false,
                    'saatler' => null,
                    'hata' => isletme_gun_adlari()[$d] . ' için açılış ve kapanış aynı olamaz.',
                ];
            }
        }
        $out[$d] = [
            'kapali' => $kapali,
            'acilis' => $acilis,
            'kapanis' => $kapanis,
        ];
    }

    if (!$enAzBirAcik) {
        return [
            'ok' => false,
            'saatler' => null,
            'hata' => 'En az bir gün açık olmalı.',
        ];
    }

    return ['ok' => true, 'saatler' => $out, 'hata' => null];
}

/**
 * İşletme şu an sipariş alıyor mu?
 *
 * @param array<string, mixed> $isletme
 */
function isletme_acik_mi(array $isletme, ?DateTimeInterface $now = null): bool
{
    if (($isletme['durum'] ?? '') !== '' && ($isletme['durum'] ?? '') !== 'aktif') {
        return false;
    }
    if ((int) ($isletme['manuel_kapali'] ?? 0) === 1) {
        return false;
    }

    $saatler = isletme_calisma_saatleri_parse($isletme['calisma_saatleri'] ?? null);
    if ($saatler === null) {
        // Henüz ayarlanmamışsa sipariş açık kalsın (eski işletmeler).
        return true;
    }

    $now = $now ?? new DateTimeImmutable('now');
    $gun = (int) $now->format('N');
    $dakika = ((int) $now->format('G') * 60) + (int) $now->format('i');
    $bugun = $saatler[$gun] ?? null;
    if ($bugun === null || !empty($bugun['kapali'])) {
        // Gece yarısını aşan dünün penceresi
        $dun = $gun === 1 ? 7 : $gun - 1;
        $dunRow = $saatler[$dun] ?? null;
        if ($dunRow && empty($dunRow['kapali'])) {
            $a = isletme_saat_to_dakika($dunRow['acilis']);
            $k = isletme_saat_to_dakika($dunRow['kapanis']);
            if ($a !== null && $k !== null && $k < $a && $dakika < $k) {
                return true;
            }
        }

        return false;
    }

    $acilis = isletme_saat_to_dakika($bugun['acilis']);
    $kapanis = isletme_saat_to_dakika($bugun['kapanis']);
    if ($acilis === null || $kapanis === null) {
        return false;
    }
    if ($kapanis > $acilis) {
        return $dakika >= $acilis && $dakika < $kapanis;
    }
    // Gece yarısını aşan (ör. 22:00–02:00)
    return $dakika >= $acilis || $dakika < $kapanis;
}

function isletme_saat_to_dakika(string $saat): ?int
{
    $n = isletme_saat_normalize($saat);
    if ($n === null) {
        return null;
    }
    [$h, $m] = array_map('intval', explode(':', $n));

    return ($h * 60) + $m;
}

/**
 * Açık gün/saat özeti (müşteri uyarısı için).
 *
 * @param array<string, mixed> $isletme
 */
function isletme_calisma_ozet(array $isletme): string
{
    $saatler = isletme_calisma_saatleri_parse($isletme['calisma_saatleri'] ?? null);
    if ($saatler === null) {
        return 'Çalışma saatleri henüz belirtilmedi.';
    }

    $adlar = isletme_gun_adlari();
    $gruplar = [];
    $mevcut = null;
    foreach ($saatler as $gun => $row) {
        $key = !empty($row['kapali'])
            ? 'kapali'
            : ($row['acilis'] . '-' . $row['kapanis']);
        if ($mevcut === null || $mevcut['key'] !== $key) {
            if ($mevcut !== null) {
                $gruplar[] = $mevcut;
            }
            $mevcut = [
                'key' => $key,
                'bas' => (int) $gun,
                'bit' => (int) $gun,
                'kapali' => !empty($row['kapali']),
                'acilis' => (string) $row['acilis'],
                'kapanis' => (string) $row['kapanis'],
            ];
        } else {
            $mevcut['bit'] = (int) $gun;
        }
    }
    if ($mevcut !== null) {
        $gruplar[] = $mevcut;
    }

    $parcalar = [];
    foreach ($gruplar as $g) {
        if (!empty($g['kapali'])) {
            continue;
        }
        $gunEtiket = $g['bas'] === $g['bit']
            ? $adlar[$g['bas']]
            : ($adlar[$g['bas']] . '–' . $adlar[$g['bit']]);
        $parcalar[] = $gunEtiket . ' ' . $g['acilis'] . '–' . $g['kapanis'];
    }

    return $parcalar !== []
        ? implode(', ', $parcalar)
        : 'Açık gün tanımlanmamış.';
}

/**
 * Kapalı işletme için müşteri mesajı.
 *
 * @param array<string, mixed> $isletme
 */
function isletme_kapali_mesaj(array $isletme): string
{
    $ozet = isletme_calisma_ozet($isletme);
    if ((int) ($isletme['manuel_kapali'] ?? 0) === 1) {
        return 'İşletme şu an kapalı. ' . $ozet . ' saatleri arasında açıktır.';
    }

    return 'İşletme kapalı. ' . $ozet . ' saatleri arasında açıktır.';
}

/**
 * Bir sonraki açılış anı (DateTimeImmutable) veya null.
 *
 * @param array<string, mixed> $isletme
 */
function isletme_sonraki_acilis(array $isletme, ?DateTimeInterface $now = null): ?DateTimeImmutable
{
    if (isletme_acik_mi($isletme, $now)) {
        return null;
    }

    $saatler = isletme_calisma_saatleri_parse($isletme['calisma_saatleri'] ?? null);
    if ($saatler === null) {
        return null;
    }

    $now = $now instanceof DateTimeImmutable
        ? $now
        : ($now !== null ? DateTimeImmutable::createFromInterface($now) : new DateTimeImmutable('now'));

    // Bugünden itibaren 8 gün tara (gece yarısı aşımı dahil)
    for ($offset = 0; $offset <= 7; $offset++) {
        $gunTarih = $now->modify('+' . $offset . ' day')->setTime(0, 0);
        $gunNo = (int) $gunTarih->format('N');
        $row = $saatler[$gunNo] ?? null;
        if ($row === null || !empty($row['kapali'])) {
            continue;
        }
        $acilisDk = isletme_saat_to_dakika((string) $row['acilis']);
        if ($acilisDk === null) {
            continue;
        }
        $acilis = $gunTarih->setTime(intdiv($acilisDk, 60), $acilisDk % 60);
        if ($acilis > $now) {
            return $acilis;
        }
    }

    return null;
}

/**
 * Kapalı işletme için «açılmasına X saat kaldı» metni.
 *
 * @param array<string, mixed> $isletme
 */
function isletme_acilmasina_kalan_metin(array $isletme, ?DateTimeInterface $now = null): ?string
{
    // Geçici manuel kapalıda sonraki açılış bilinmez.
    if ((int) ($isletme['manuel_kapali'] ?? 0) === 1) {
        return null;
    }

    $acilis = isletme_sonraki_acilis($isletme, $now);
    if ($acilis === null) {
        return null;
    }

    $now = $now instanceof DateTimeImmutable
        ? $now
        : ($now !== null ? DateTimeImmutable::createFromInterface($now) : new DateTimeImmutable('now'));

    $saniye = max(0, $acilis->getTimestamp() - $now->getTimestamp());
    $dakika = (int) ceil($saniye / 60);
    if ($dakika < 1) {
        $dakika = 1;
    }

    if ($dakika < 60) {
        return 'açılmasına ' . $dakika . ' dk kaldı';
    }

    $saat = (int) floor($dakika / 60);
    if ($saat < 48) {
        return 'açılmasına ' . $saat . ' saat kaldı';
    }

    $gun = (int) floor($saat / 24);

    return 'açılmasına ' . $gun . ' gün kaldı';
}

/**
 * Google Maps / Apple Maps / Yandex / OSM https linkini doğrula.
 */
function normalize_harita_link(?string $raw): ?string
{
    $raw = trim((string) $raw);
    if ($raw === '') {
        return null;
    }
    if (!preg_match('#^https?://#i', $raw)) {
        $raw = 'https://' . ltrim($raw, '/');
    }
    if (!filter_var($raw, FILTER_VALIDATE_URL)) {
        return null;
    }
    $host = strtolower((string) (parse_url($raw, PHP_URL_HOST) ?? ''));
    $allowed = [
        'maps.google.com',
        'www.google.com',
        'google.com',
        'goo.gl',
        'maps.app.goo.gl',
        'maps.apple.com',
        'yandex.com.tr',
        'yandex.com',
        'yandex.ru',
        'www.openstreetmap.org',
        'openstreetmap.org',
    ];
    $ok = false;
    foreach ($allowed as $h) {
        if ($host === $h || str_ends_with($host, '.' . $h)) {
            $ok = true;
            break;
        }
    }
    // google.* / maps.google.*
    if (!$ok && (str_contains($host, 'google.') || str_contains($host, 'goo.gl'))) {
        $ok = true;
    }
    return $ok ? $raw : null;
}

/**
 * Platform → işletme online kart kazancı aktarımları.
 *
 * @return array{aktarilan:float,bekleyen:float}
 */
function isletme_kart_aktarim_ozet(PDO $pdo, int $isletmeId): array
{
    ensure_isletme_odeme_aktarimlari_table($pdo);

    $onay = $pdo->prepare(
        "SELECT COALESCE(SUM(tutar), 0) FROM isletme_odeme_aktarimlari
         WHERE isletme_id = ? AND durum = 'onaylandi'"
    );
    $onay->execute([$isletmeId]);
    $bekleyen = $pdo->prepare(
        "SELECT COALESCE(SUM(tutar), 0) FROM isletme_odeme_aktarimlari
         WHERE isletme_id = ? AND durum = 'beklemede'"
    );
    $bekleyen->execute([$isletmeId]);

    return [
        'aktarilan' => round((float) $onay->fetchColumn(), 2),
        'bekleyen' => round((float) $bekleyen->fetchColumn(), 2),
    ];
}

/**
 * İşletme bazlı alınacak / verilecek mutabakat.
 *
 * @return array{
 *   toplam_alinacak:float,
 *   toplam_verilecek:float,
 *   toplam_aktarilan:float,
 *   toplam_kalan_verilecek:float,
 *   isletme_adet:int,
 *   satirlar:list<array<string,mixed>>
 * }
 */
function yonetim_isletme_mutabakat(PDO $pdo): array
{
    $defaultKomisyon = (float) app_config('muhasebe.komisyon_orani', 0.10);
    $defaultOdeme = (float) app_config('muhasebe.odeme_kesinti_orani', 0.025);
    $defaultKurye = (float) app_config('muhasebe.kurye_ucreti', 29.90);

    ensure_isletme_odeme_aktarimlari_table($pdo);

    $isletmeler = $pdo->query(
        'SELECT id, isletme_adi, durum, komisyon_orani, odeme_kesinti_orani, kurye_ucreti
         FROM isletmeler
         ORDER BY isletme_adi ASC'
    )->fetchAll();

    $kart = yonetim_kart_isletmeye_odenecek($pdo);
    $kartById = [];
    foreach ($kart['isletmeler'] as $g) {
        $kartById[(int) $g['id']] = $g;
    }

    $satirlar = [];
    $toplamAlinacak = 0.0;
    $toplamVerilecek = 0.0;
    $toplamAktarilan = 0.0;
    $toplamKalanVerilecek = 0.0;

    foreach ($isletmeler as $row) {
        $id = (int) $row['id'];
        $komisyon = (float) ($row['komisyon_orani'] ?? $defaultKomisyon);
        $odeme = (float) ($row['odeme_kesinti_orani'] ?? $defaultOdeme);
        $kurye = (float) ($row['kurye_ucreti'] ?? $defaultKurye);
        $borc = isletme_platform_borc($pdo, $id, $komisyon, $odeme, $kurye);
        $aktarim = isletme_kart_aktarim_ozet($pdo, $id);
        $kartRow = $kartById[$id] ?? null;

        $alinacak = (float) $borc['kalan'];
        $bekleyenBorc = (float) $borc['bekleyen'];
        $brutVerilecek = $kartRow ? (float) $kartRow['isletmeye'] : 0.0;
        $aktarilan = (float) $aktarim['aktarilan'];
        $kalanVerilecek = max(0.0, round($brutVerilecek - $aktarilan, 2));
        $net = round($kalanVerilecek - $alinacak, 2);

        if (
            $alinacak <= 0.001
            && $bekleyenBorc <= 0.001
            && $brutVerilecek <= 0.001
            && $aktarilan <= 0.001
        ) {
            continue;
        }

        $satirlar[] = [
            'id' => $id,
            'isletme_adi' => (string) $row['isletme_adi'],
            'durum' => (string) $row['durum'],
            'alinacak' => $alinacak,
            'borc_kesinti' => (float) $borc['kesinti'],
            'borc_odenen' => (float) $borc['odenen'],
            'borc_bekleyen' => $bekleyenBorc,
            'borc_komisyon' => (float) $borc['ozet']['komisyon'],
            'borc_kurye' => (float) $borc['ozet']['kurye'],
            'kart_siparis' => $kartRow ? (int) $kartRow['siparis_adet'] : 0,
            'kart_musteri' => $kartRow ? (float) $kartRow['musteri'] : 0.0,
            'kart_komisyon' => $kartRow ? (float) $kartRow['komisyon'] : 0.0,
            'kart_odeme' => $kartRow ? (float) $kartRow['odeme'] : 0.0,
            'kart_kurye' => $kartRow ? (float) $kartRow['kurye'] : 0.0,
            'verilecek_brut' => $brutVerilecek,
            'aktarilan' => $aktarilan,
            'aktarim_bekleyen' => (float) $aktarim['bekleyen'],
            'kalan_verilecek' => $kalanVerilecek,
            'net' => $net,
        ];

        $toplamAlinacak += $alinacak;
        $toplamVerilecek += $brutVerilecek;
        $toplamAktarilan += $aktarilan;
        $toplamKalanVerilecek += $kalanVerilecek;
    }

    usort($satirlar, static function (array $a, array $b): int {
        $aAbs = abs((float) $a['net']) + (float) $a['alinacak'] + (float) $a['kalan_verilecek'];
        $bAbs = abs((float) $b['net']) + (float) $b['alinacak'] + (float) $b['kalan_verilecek'];
        return $bAbs <=> $aAbs;
    });

    return [
        'toplam_alinacak' => round($toplamAlinacak, 2),
        'toplam_verilecek' => round($toplamVerilecek, 2),
        'toplam_aktarilan' => round($toplamAktarilan, 2),
        'toplam_kalan_verilecek' => round($toplamKalanVerilecek, 2),
        'isletme_adet' => count($satirlar),
        'satirlar' => $satirlar,
    ];
}

/**
 * Tek işletme mutabakat detayı.
 *
 * @return array<string,mixed>|null
 */
function yonetim_isletme_mutabakat_detay(PDO $pdo, int $isletmeId): ?array
{
    $defaultKomisyon = (float) app_config('muhasebe.komisyon_orani', 0.10);
    $defaultOdeme = (float) app_config('muhasebe.odeme_kesinti_orani', 0.025);
    $defaultKurye = (float) app_config('muhasebe.kurye_ucreti', 29.90);

    $stmt = $pdo->prepare(
        'SELECT id, isletme_adi, durum, komisyon_orani, odeme_kesinti_orani, kurye_ucreti
         FROM isletmeler WHERE id = ? LIMIT 1'
    );
    $stmt->execute([$isletmeId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }

    $komisyon = (float) ($row['komisyon_orani'] ?? $defaultKomisyon);
    $odeme = (float) ($row['odeme_kesinti_orani'] ?? $defaultOdeme);
    $kurye = (float) ($row['kurye_ucreti'] ?? $defaultKurye);
    $borc = isletme_platform_borc($pdo, $isletmeId, $komisyon, $odeme, $kurye);
    $kart = yonetim_kart_isletmeye_odenecek($pdo, null, null, $isletmeId);
    $aktarim = isletme_kart_aktarim_ozet($pdo, $isletmeId);

    $alinacak = (float) $borc['kalan'];
    $brutVerilecek = (float) $kart['toplam_isletmeye'];
    $aktarilan = (float) $aktarim['aktarilan'];
    $kalanVerilecek = max(0.0, round($brutVerilecek - $aktarilan, 2));

    ensure_isletme_odeme_aktarimlari_table($pdo);
    $aktarimlarStmt = $pdo->prepare(
        'SELECT * FROM isletme_odeme_aktarimlari
         WHERE isletme_id = ?
         ORDER BY created_at DESC, id DESC
         LIMIT 30'
    );
    $aktarimlarStmt->execute([$isletmeId]);

    $borcOdemelerStmt = $pdo->prepare(
        'SELECT * FROM isletme_borc_odemeleri
         WHERE isletme_id = ?
         ORDER BY created_at DESC, id DESC
         LIMIT 30'
    );
    $borcOdemelerStmt->execute([$isletmeId]);

    return [
        'id' => $isletmeId,
        'isletme_adi' => (string) $row['isletme_adi'],
        'durum' => (string) $row['durum'],
        'oranlar' => [
            'komisyon' => $komisyon,
            'odeme' => $odeme,
            'kurye' => $kurye,
        ],
        'alinacak' => $alinacak,
        'borc' => $borc,
        'borc_kalemler' => $borc['ozet']['kalemler'] ?? [],
        'borc_odemeler' => $borcOdemelerStmt->fetchAll(),
        'verilecek_brut' => $brutVerilecek,
        'aktarilan' => $aktarilan,
        'aktarim_bekleyen' => (float) $aktarim['bekleyen'],
        'kalan_verilecek' => $kalanVerilecek,
        'net' => round($kalanVerilecek - $alinacak, 2),
        'kart' => $kart,
        'aktarimlar' => $aktarimlarStmt->fetchAll(),
    ];
}

/**
 * Son tamamlanmış cumartesi (bugün cumartesi ise bir önceki haftanın cumartesi).
 * Platform ödemeleri en geç bu tarihe kadar yapılmalıdır.
 */
function platform_borc_vade_cumartesi(?DateTimeInterface $now = null): string
{
    $today = $now !== null
        ? DateTimeImmutable::createFromInterface($now)->setTime(0, 0)
        : new DateTimeImmutable('today');

    return $today->modify('last saturday')->format('Y-m-d');
}

/**
 * Cumartesi vadesi geçmiş platform borcu ve uyarı seviyesi.
 * soft: Pazar–Pazartesi · hard: Salı ve sonrası (çarşamba kısıtlama uyarısı).
 *
 * @return array{
 *   aktif:bool,
 *   seviye:?string,
 *   tutar:float,
 *   vade:string,
 *   gun_gecikme:int,
 *   baslik:string,
 *   mesaj:string
 * }
 */
function isletme_platform_borc_uyari(
    PDO $pdo,
    int $isletmeId,
    float $komisyonOran,
    float $odemeOran,
    float $kuryeUcret,
    ?DateTimeInterface $now = null
): array {
    $empty = [
        'aktif' => false,
        'seviye' => null,
        'tutar' => 0.0,
        'vade' => '',
        'gun_gecikme' => 0,
        'baslik' => '',
        'mesaj' => '',
    ];

    if ($isletmeId <= 0) {
        return $empty;
    }

    $today = $now !== null
        ? DateTimeImmutable::createFromInterface($now)->setTime(0, 0)
        : new DateTimeImmutable('today');
    $vade = platform_borc_vade_cumartesi($today);
    $gunGecikme = (int) ((strtotime($today->format('Y-m-d')) - strtotime($vade)) / 86400);
    if ($gunGecikme < 1) {
        return $empty;
    }

    $stmt = $pdo->prepare(
        "SELECT id, toplam, created_at, updated_at, teslimat_modu, kurye_cagrildi_at, odeme_yontemi,
                COALESCE(updated_at, created_at) AS teslim_tarihi
         FROM siparisler
         WHERE isletme_id = ? AND durum = 'teslim'
           AND DATE(COALESCE(updated_at, created_at)) <= ?"
    );
    $stmt->execute([$isletmeId, $vade]);
    $ozet = muhasebe_siparis_ozet($stmt->fetchAll(), $komisyonOran, $odemeOran, $kuryeUcret);
    $kesinti = round((float) $ozet['toplam_gider'], 2);

    $odenenStmt = $pdo->prepare(
        "SELECT COALESCE(SUM(tutar), 0) FROM isletme_borc_odemeleri
         WHERE isletme_id = ? AND durum = 'onaylandi'"
    );
    $odenenStmt->execute([$isletmeId]);
    $odenen = round((float) $odenenStmt->fetchColumn(), 2);
    $tutar = max(0.0, round($kesinti - $odenen, 2));

    if ($tutar <= 0.001) {
        return $empty;
    }

    // 1–2 gün (Pazar–Pazartesi): soft · 3+ gün (Salı+): hard
    $seviye = $gunGecikme >= 3 ? 'hard' : 'soft';
    $vadeLabel = date('d.m.Y', strtotime($vade));

    if ($seviye === 'hard') {
        $baslik = 'Acil: platform borcu';
        $mesaj = 'Borcunuz bulunmaktadır (' . money($tutar) . '). '
            . 'Cumartesi vadesi (' . $vadeLabel . ') geçti. '
            . 'Ödeme yapılmazsa çarşamba günü işletme hesabınıza kısıtlama uygulanacaktır. '
            . 'En kısa sürede Platform ödeme sayfasından ödemenizi tamamlayın.';
    } else {
        $baslik = 'Platform borcunuz bulunuyor';
        $mesaj = 'Borcunuz bulunmaktadır (' . money($tutar) . '). '
            . 'Platform ödemeleri en geç cumartesi günleri yapılmalıdır. '
            . 'En kısa sürede ödeme yapmalısınız.';
    }

    return [
        'aktif' => true,
        'seviye' => $seviye,
        'tutar' => $tutar,
        'vade' => $vade,
        'gun_gecikme' => $gunGecikme,
        'baslik' => $baslik,
        'mesaj' => $mesaj,
    ];
}

/**
 * @return array<string, mixed>
 */
function kuryego_config(?string $key = null, mixed $default = null): mixed
{
    static $cfg = null;
    if ($cfg === null) {
        $path = __DIR__ . '/../config/kuryego.php';
        $cfg = is_file($path) ? (require $path) : [];
        if (!is_array($cfg)) {
            $cfg = [];
        }
    }
    if ($key === null) {
        return $cfg;
    }
    return $cfg[$key] ?? $default;
}

function kuryego_il_normalize(string $il): string
{
    $il = trim($il);
    if ($il === '') {
        return '';
    }
    if (function_exists('mb_strtoupper')) {
        return mb_strtoupper($il, 'UTF-8');
    }
    return strtoupper($il);
}

/** İşletmenin ili KuryeGO hizmet bölgesinde mi? */
function kuryego_bolgede_mi(?string $il): bool
{
    if (!(bool) kuryego_config('enabled', true)) {
        return false;
    }
    $norm = kuryego_il_normalize((string) $il);
    if ($norm === '') {
        return false;
    }
    $iller = kuryego_config('hizmet_iller', []);
    if (!is_array($iller) || $iller === []) {
        return false;
    }
    foreach ($iller as $hizmetIl) {
        if (kuryego_il_normalize((string) $hizmetIl) === $norm) {
            return true;
        }
    }
    return false;
}

function kuryego_bolge_yok_mesaj(): string
{
    return (string) kuryego_config(
        'bolge_yok_mesaj',
        'İşletmenizin bulunduğu bölgede şu anlık KuryeGO kuryesi bulunmamaktadır. En kısa sürede kurye tedarik edilerek bölgenizde hizmet verilecektir.'
    );
}

function ensure_musteri_hesap_durum(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $cols = $pdo->query('SHOW COLUMNS FROM kullanicilar')->fetchAll();
        $names = [];
        foreach ($cols as $col) {
            $names[strtolower((string) $col['Field'])] = true;
        }
        if (!isset($names['hesap_durum'])) {
            $pdo->exec(
                "ALTER TABLE kullanicilar
                 ADD COLUMN hesap_durum ENUM('aktif','askida') NOT NULL DEFAULT 'aktif'"
            );
        }
    } catch (Throwable) {
    }
}

function musteri_hesabi_askida(PDO $pdo, int $kullaniciId): bool
{
    if ($kullaniciId < 1) {
        return false;
    }
    ensure_musteri_hesap_durum($pdo);
    $stmt = $pdo->prepare(
        "SELECT hesap_durum FROM kullanicilar WHERE id = ? AND rol = 'musteri' LIMIT 1"
    );
    $stmt->execute([$kullaniciId]);
    return (string) $stmt->fetchColumn() === 'askida';
}

function kuryego_kullanim_kapali_mesaj(): string
{
    return 'Platform kuryesi bu işletme için kapalı. Yeniden açılması için yönetim panelinden KuryeGO kullanımı açılmalı.';
}

/** Bağlı hesap duruyorsa false. Kayıt yoksa kullanım açık sayılır. */
function kuryego_kullanim_acik(PDO $pdo, int $isletmeId): bool
{
    if ($isletmeId < 1 || !function_exists('kuryego_ensure_schema')) {
        return true;
    }
    kuryego_ensure_schema($pdo);
    $stmt = $pdo->prepare('SELECT kuryego_kullanim FROM isletmeler WHERE id = ? LIMIT 1');
    $stmt->execute([$isletmeId]);
    $val = $stmt->fetchColumn();
    if ($val === false) {
        return true;
    }
    return (int) $val === 1;
}

/**
 * @return array{0:int,1:int} [ay, yil] — yil 4 haneli; parse başarısızsa [0, 0]
 */
function parse_card_expiry(string $skt): array
{
    $digits = preg_replace('/\D+/', '', $skt) ?? '';
    if (strlen($digits) < 3 || strlen($digits) > 4) {
        return [0, 0];
    }
    // 3 hane: MYY → ay tek hane; 4 hane: MMYY
    if (strlen($digits) === 3) {
        $ay = (int) $digits[0];
        $yy = (int) substr($digits, 1, 2);
    } else {
        $ay = (int) substr($digits, 0, 2);
        $yy = (int) substr($digits, 2, 2);
    }
    $yil = $yy >= 70 ? 1900 + $yy : 2000 + $yy;
    return [$ay, $yil];
}

function validate_card_input(string $number, string $holder, int $ay, int $yil, string $cvv): ?string
{
    $digits = normalize_card_number($number);
    $holder = trim($holder);
    $cvvDigits = preg_replace('/\D+/', '', $cvv) ?? '';

    if ($holder === '') {
        return 'Kart üzerindeki isim zorunlu.';
    }
    if (strlen($digits) < 13 || strlen($digits) > 19) {
        return 'Kart numarası geçersiz.';
    }
    if ($ay < 1 || $ay > 12) {
        return 'Son kullanma tarihi geçersiz. Örn. 12/27';
    }
    if ($yil < 2000 || $yil > 2100) {
        return 'Son kullanma tarihi geçersiz. Örn. 12/27';
    }
    $nowY = (int) date('Y');
    $nowM = (int) date('n');
    if ($yil < $nowY || ($yil === $nowY && $ay < $nowM)) {
        return 'Kartın son kullanma tarihi geçmiş.';
    }
    if (strlen($cvvDigits) !== 3) {
        return 'CVV 3 haneli olmalı.';
    }
    return null;
}

/**
 * @return list<array{grup:array<string,mixed>,secenekler:list<array<string,mixed>>}>
 */
function urun_secenek_gruplari(PDO $pdo, int $urunId): array
{
    $grupStmt = $pdo->prepare(
        'SELECT * FROM urun_secenek_gruplari
         WHERE urun_id = ?
         ORDER BY sira ASC, id ASC'
    );
    $grupStmt->execute([$urunId]);
    $gruplar = $grupStmt->fetchAll();
    if (!$gruplar) {
        return [];
    }

    $secenekStmt = $pdo->prepare(
        'SELECT * FROM urun_secenekleri
         WHERE grup_id = ? AND aktif = 1
         ORDER BY sira ASC, id ASC'
    );

    $out = [];
    foreach ($gruplar as $grup) {
        $secenekStmt->execute([(int) $grup['id']]);
        $secenekler = $secenekStmt->fetchAll();
        if (!$secenekler) {
            continue;
        }
        $out[] = [
            'grup' => $grup,
            'secenekler' => $secenekler,
        ];
    }
    return $out;
}

/**
 * Panel düzenleme: pasif seçenekler dahil tüm gruplar.
 *
 * @return list<array{grup:array<string,mixed>,secenekler:list<array<string,mixed>>}>
 */
function urun_secenek_gruplari_panel(PDO $pdo, int $urunId): array
{
    $grupStmt = $pdo->prepare(
        'SELECT * FROM urun_secenek_gruplari
         WHERE urun_id = ?
         ORDER BY sira ASC, id ASC'
    );
    $grupStmt->execute([$urunId]);
    $gruplar = $grupStmt->fetchAll();
    if (!$gruplar) {
        return [];
    }

    $secenekStmt = $pdo->prepare(
        'SELECT * FROM urun_secenekleri
         WHERE grup_id = ?
         ORDER BY sira ASC, id ASC'
    );

    $out = [];
    foreach ($gruplar as $grup) {
        $secenekStmt->execute([(int) $grup['id']]);
        $out[] = [
            'grup' => $grup,
            'secenekler' => $secenekStmt->fetchAll(),
        ];
    }
    return $out;
}

/**
 * Ürün özelleştirme gruplarını POST verisinden senkronize eder.
 *
 * @param array<int|string,mixed> $gruplarPost
 */
function urun_secenekleri_senkronize(PDO $pdo, int $urunId, array $gruplarPost): void
{
    $pdo->beginTransaction();
    try {
        $own = $pdo->prepare('SELECT id FROM urun_secenek_gruplari WHERE id = ? AND urun_id = ? LIMIT 1');
        $ownSec = $pdo->prepare(
            'SELECT s.id FROM urun_secenekleri s
             JOIN urun_secenek_gruplari g ON g.id = s.grup_id
             WHERE s.id = ? AND g.urun_id = ? LIMIT 1'
        );

        $insertGrup = $pdo->prepare(
            'INSERT INTO urun_secenek_gruplari (urun_id, baslik, tip, zorunlu, sira)
             VALUES (?, ?, ?, ?, ?)'
        );
        $updateGrup = $pdo->prepare(
            'UPDATE urun_secenek_gruplari
             SET baslik = ?, tip = ?, zorunlu = ?, sira = ?
             WHERE id = ? AND urun_id = ?'
        );
        $insertSec = $pdo->prepare(
            'INSERT INTO urun_secenekleri (grup_id, ad, fiyat_farki, sira, aktif)
             VALUES (?, ?, ?, ?, ?)'
        );
        $updateSec = $pdo->prepare(
            'UPDATE urun_secenekleri
             SET ad = ?, fiyat_farki = ?, sira = ?, aktif = ?
             WHERE id = ? AND grup_id = ?'
        );

        $keepGroupIds = [];
        $grupSira = 0;

        foreach ($gruplarPost as $g) {
            if (!is_array($g)) {
                continue;
            }
            $baslik = trim((string) ($g['baslik'] ?? ''));
            if ($baslik === '') {
                continue;
            }

            $grupSira++;
            $tip = ((string) ($g['tip'] ?? 'cok')) === 'tek' ? 'tek' : 'cok';
            $zorunlu = !empty($g['zorunlu']) ? 1 : 0;
            $sira = (int) ($g['sira'] ?? $grupSira);
            if ($sira < 0) {
                $sira = $grupSira;
            }
            $gid = (int) ($g['id'] ?? 0);

            if ($gid > 0) {
                $own->execute([$gid, $urunId]);
                if (!$own->fetch()) {
                    continue;
                }
                $updateGrup->execute([$baslik, $tip, $zorunlu, $sira, $gid, $urunId]);
            } else {
                $insertGrup->execute([$urunId, $baslik, $tip, $zorunlu, $sira]);
                $gid = (int) $pdo->lastInsertId();
            }
            if ($gid < 1) {
                continue;
            }
            $keepGroupIds[] = $gid;

            $keepSecIds = [];
            $secSira = 0;
            $secenekler = $g['secenekler'] ?? [];
            if (!is_array($secenekler)) {
                $secenekler = [];
            }

            foreach ($secenekler as $s) {
                if (!is_array($s)) {
                    continue;
                }
                $ad = trim((string) ($s['ad'] ?? ''));
                if ($ad === '') {
                    continue;
                }
                $secSira++;
                $sid = (int) ($s['id'] ?? 0);
                $fiyatRaw = str_replace(',', '.', trim((string) ($s['fiyat_farki'] ?? '0')));
                $fiyat = round((float) $fiyatRaw, 2);
                $optSira = (int) ($s['sira'] ?? $secSira);
                if ($optSira < 0) {
                    $optSira = $secSira;
                }
                $aktif = !empty($s['aktif']) ? 1 : 0;

                if ($sid > 0) {
                    $ownSec->execute([$sid, $urunId]);
                    if (!$ownSec->fetch()) {
                        continue;
                    }
                    $updateSec->execute([$ad, $fiyat, $optSira, $aktif, $sid, $gid]);
                    $keepSecIds[] = $sid;
                } else {
                    $insertSec->execute([$gid, $ad, $fiyat, $optSira, $aktif]);
                    $newId = (int) $pdo->lastInsertId();
                    if ($newId > 0) {
                        $keepSecIds[] = $newId;
                    }
                }
            }

            if ($keepSecIds !== []) {
                $placeholders = implode(',', array_fill(0, count($keepSecIds), '?'));
                $delSec = $pdo->prepare(
                    "DELETE FROM urun_secenekleri WHERE grup_id = ? AND id NOT IN ({$placeholders})"
                );
                $delSec->execute(array_merge([$gid], $keepSecIds));
            } else {
                $pdo->prepare('DELETE FROM urun_secenekleri WHERE grup_id = ?')->execute([$gid]);
            }
        }

        if ($keepGroupIds !== []) {
            $placeholders = implode(',', array_fill(0, count($keepGroupIds), '?'));
            $delGrup = $pdo->prepare(
                "DELETE FROM urun_secenek_gruplari WHERE urun_id = ? AND id NOT IN ({$placeholders})"
            );
            $delGrup->execute(array_merge([$urunId], $keepGroupIds));
        } else {
            $pdo->prepare('DELETE FROM urun_secenek_gruplari WHERE urun_id = ?')->execute([$urunId]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function urun_has_secenek(PDO $pdo, int $urunId): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1
         FROM urun_secenek_gruplari g
         JOIN urun_secenekleri s ON s.grup_id = g.id AND s.aktif = 1
         WHERE g.urun_id = ?
         LIMIT 1'
    );
    $stmt->execute([$urunId]);
    return (bool) $stmt->fetchColumn();
}

/**
 * @param list<int> $secenekIds
 * @return array{ok:bool,hata:?string,secenekler:list<array{id:int,ad:string,fiyat_farki:float,grup:string}>,ekstra:float,ozet:string}
 */
function resolve_urun_secenekleri(PDO $pdo, int $urunId, array $secenekIds): array
{
    $gruplar = urun_secenek_gruplari($pdo, $urunId);
    $secenekIds = array_values(array_unique(array_map('intval', $secenekIds)));
    $secenekIds = array_filter($secenekIds, static fn(int $id) => $id > 0);

    $byId = [];
    foreach ($gruplar as $block) {
        foreach ($block['secenekler'] as $secenek) {
            $byId[(int) $secenek['id']] = [
                'id' => (int) $secenek['id'],
                'ad' => (string) $secenek['ad'],
                'fiyat_farki' => (float) $secenek['fiyat_farki'],
                'grup' => (string) $block['grup']['baslik'],
                'grup_id' => (int) $block['grup']['id'],
                'tip' => (string) $block['grup']['tip'],
            ];
        }
    }

    foreach ($secenekIds as $id) {
        if (!isset($byId[$id])) {
            return [
                'ok' => false,
                'hata' => 'Geçersiz ürün seçeneği.',
                'secenekler' => [],
                'ekstra' => 0.0,
                'ozet' => '',
            ];
        }
    }

    // Zorunlu tek seçim grupları
    foreach ($gruplar as $block) {
        $grup = $block['grup'];
        $grupId = (int) $grup['id'];
        $secilen = array_values(array_filter(
            $secenekIds,
            static fn(int $id) => ($byId[$id]['grup_id'] ?? 0) === $grupId
        ));

        if ((string) $grup['tip'] === 'tek' && count($secilen) > 1) {
            return [
                'ok' => false,
                'hata' => $grup['baslik'] . ' için yalnızca bir seçim yapabilirsin.',
                'secenekler' => [],
                'ekstra' => 0.0,
                'ozet' => '',
            ];
        }

        if ((int) $grup['zorunlu'] === 1 && count($secilen) < 1) {
            return [
                'ok' => false,
                'hata' => $grup['baslik'] . ' seçimi zorunlu.',
                'secenekler' => [],
                'ekstra' => 0.0,
                'ozet' => '',
            ];
        }
    }

    $secilenDetay = [];
    $ekstra = 0.0;
    foreach ($secenekIds as $id) {
        $row = $byId[$id];
        $secilenDetay[] = [
            'id' => $row['id'],
            'ad' => $row['ad'],
            'fiyat_farki' => $row['fiyat_farki'],
            'grup' => $row['grup'],
        ];
        $ekstra += $row['fiyat_farki'];
    }

    $ozetParts = [];
    foreach ($secilenDetay as $s) {
        $label = $s['ad'];
        if ($s['fiyat_farki'] > 0) {
            $label .= ' (+' . number_format($s['fiyat_farki'], 2, ',', '.') . ' ₺)';
        }
        $ozetParts[] = $label;
    }

    return [
        'ok' => true,
        'hata' => null,
        'secenekler' => $secilenDetay,
        'ekstra' => $ekstra,
        'ozet' => implode(', ', $ozetParts),
    ];
}

/**
 * Kategori adını ASCII anahtara indirger (İ→i, ç→c vb.).
 */
function kategori_gorsel_key(string $ad): string
{
    $key = mb_strtolower(trim($ad), 'UTF-8');
    // mb_strtolower("İ") → "i" + combining dot (U+0307)
    $key = str_replace("\u{0307}", '', $key);
    $key = strtr($key, [
        'ı' => 'i', 'İ' => 'i',
        'ş' => 's', 'Ş' => 's',
        'ğ' => 'g', 'Ğ' => 'g',
        'ü' => 'u', 'Ü' => 'u',
        'ö' => 'o', 'Ö' => 'o',
        'ç' => 'c', 'Ç' => 'c',
    ]);
    return $key;
}

/**
 * kategoriler.gorsel kolonunu garanti eder.
 */
function ensure_kategoriler_gorsel_column(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    try {
        $cols = $pdo->query('SHOW COLUMNS FROM kategoriler')->fetchAll();
        $has = false;
        foreach ($cols as $col) {
            if (strtolower((string) ($col['Field'] ?? '')) === 'gorsel') {
                $has = true;
                break;
            }
        }
        if (!$has) {
            $pdo->exec(
                'ALTER TABLE kategoriler
                 ADD COLUMN gorsel VARCHAR(500) NULL DEFAULT NULL AFTER aciklama'
            );
        }
    } catch (Throwable) {
        // tablo yoksa sessiz
    }
    $done = true;
}

/**
 * Kategori vitrin görseli: admin yüklediyse onu kullan, yoksa seed fallback.
 */
function kategori_gorsel(string $ad, int $id = 0, ?string $gorsel = null): string
{
    $gorsel = trim((string) $gorsel);
    if ($gorsel !== '') {
        if (preg_match('#^https?://#i', $gorsel)) {
            return $gorsel;
        }
        return url('/' . ltrim($gorsel, '/'));
    }

    $key = kategori_gorsel_key($ad);

    $map = [
        'icecek' => 'drink',
        'soda' => 'drink',
        'kahve' => 'coffee',
        'cay' => 'tea',
        'atistirmalik' => 'snack',
        'cip' => 'chips',
        'kuruyemis' => 'nuts',
        'temel gida' => 'grocery',
        'market' => 'grocery',
        'sut' => 'dairy',
        'kahvalti' => 'breakfast',
        'tatli' => 'dessert',
        'pasta' => 'cake',
        'dondurma' => 'icecream',
        'kebap' => 'kebab',
        'izgara' => 'grill',
        'burger' => 'burger',
        'hamburger' => 'burger',
        'pizza' => 'pizza',
        'doner' => 'doner',
        'durum' => 'wrap',
        'lahmacun' => 'lahmacun',
        'pide' => 'pide',
        'corba' => 'soup',
        'salata' => 'salad',
        'deniz' => 'seafood',
        'balik' => 'seafood',
        'tavuk' => 'chicken',
        'makarna' => 'pasta',
        'wrap' => 'wrap',
        'sandvic' => 'sandwich',
        'tost' => 'toast',
        'cicek' => 'flower',
        'temizlik' => 'clean',
        'bebek' => 'baby',
        'evcil' => 'pet',
        'meyve' => 'fruit',
        'sebze' => 'veg',
        'firin' => 'bakery',
        'ekmek' => 'bread',
        'menu' => 'menu',
        'ana yemek' => 'meal',
        'ogun' => 'meal',
    ];

    foreach ($map as $needle => $seed) {
        if (str_contains($key, $needle)) {
            return 'https://picsum.photos/seed/hg-' . $seed . '/240/240';
        }
    }

    return 'https://picsum.photos/seed/hg-cat-' . max(1, $id) . '/240/240';
}

function urun_gorsel(string $ad, int $id = 0, ?string $gorsel = null): string
{
    $gorsel = trim((string) $gorsel);
    if ($gorsel !== '') {
        if (preg_match('#^https?://#i', $gorsel)) {
            return $gorsel;
        }
        return url('/' . ltrim($gorsel, '/'));
    }

    return 'https://picsum.photos/seed/hg-urun-' . max(1, $id) . '/480/320';
}

/**
 * Kategori görseli yükle; başarılıysa relative path döner.
 */
function save_kategori_gorsel_upload(array $file, int $kategoriId): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Kategori görseli yüklenemedi.');
    }
    if (($file['size'] ?? 0) > 3 * 1024 * 1024) {
        throw new RuntimeException('Görsel en fazla 3 MB olabilir.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file((string) $file['tmp_name']) ?: '';
    $map = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];
    if (!isset($map[$mime])) {
        throw new RuntimeException('Yalnızca JPG, PNG, WEBP veya GIF yükleyebilirsin.');
    }

    $dir = __DIR__ . '/../uploads/kategoriler';
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Upload klasörü oluşturulamadı.');
    }

    $relative = 'uploads/kategoriler/' . $kategoriId . '_' . bin2hex(random_bytes(4)) . '.' . $map[$mime];
    $absolute = __DIR__ . '/../' . $relative;
    if (!move_uploaded_file((string) $file['tmp_name'], $absolute)) {
        throw new RuntimeException('Görsel kaydedilemedi.');
    }

    return $relative;
}

/**
 * Ürün görseli yükle; başarılıysa relative path döner.
 */
function save_urun_gorsel_upload(array $file, int $urunId): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Görsel yüklenemedi.');
    }
    if (($file['size'] ?? 0) > 3 * 1024 * 1024) {
        throw new RuntimeException('Görsel en fazla 3 MB olabilir.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file((string) $file['tmp_name']) ?: '';
    $map = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];
    if (!isset($map[$mime])) {
        throw new RuntimeException('Yalnızca JPG, PNG, WEBP veya GIF yükleyebilirsin.');
    }

    $dir = __DIR__ . '/../uploads/urunler';
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Upload klasörü oluşturulamadı.');
    }

    $relative = 'uploads/urunler/' . $urunId . '_' . bin2hex(random_bytes(4)) . '.' . $map[$mime];
    $absolute = __DIR__ . '/../' . $relative;
    if (!move_uploaded_file((string) $file['tmp_name'], $absolute)) {
        throw new RuntimeException('Görsel kaydedilemedi.');
    }

    return $relative;
}

function reklam_gorsel_src(?string $gorsel): string
{
    $gorsel = trim((string) $gorsel);
    if ($gorsel === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $gorsel) || str_starts_with($gorsel, '//')) {
        return $gorsel;
    }

    return url('/' . ltrim($gorsel, '/'));
}

function reklam_gorsel_sil(?string $path): void
{
    $path = trim((string) $path);
    if ($path === '' || preg_match('#^https?://#i', $path) || str_starts_with($path, '//')) {
        return;
    }
    if (!str_starts_with($path, 'uploads/reklamlar/')) {
        return;
    }
    $absolute = __DIR__ . '/../' . $path;
    if (is_file($absolute)) {
        unlink($absolute);
    }
}

/**
 * Reklam görseli yükle; başarılıysa relative path döner.
 */
function save_reklam_gorsel_upload(array $file, int $reklamId): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Reklam görseli yüklenemedi.');
    }
    if (($file['size'] ?? 0) > 3 * 1024 * 1024) {
        throw new RuntimeException('Görsel en fazla 3 MB olabilir.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file((string) $file['tmp_name']) ?: '';
    $map = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];
    if (!isset($map[$mime])) {
        throw new RuntimeException('Yalnızca JPG, PNG, WEBP veya GIF yükleyebilirsin.');
    }

    $dir = __DIR__ . '/../uploads/reklamlar';
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Upload klasörü oluşturulamadı.');
    }

    $relative = 'uploads/reklamlar/' . $reklamId . '_' . bin2hex(random_bytes(4)) . '.' . $map[$mime];
    $absolute = __DIR__ . '/../' . $relative;
    if (!move_uploaded_file((string) $file['tmp_name'], $absolute)) {
        throw new RuntimeException('Görsel kaydedilemedi.');
    }

    return $relative;
}

function isletme_logo_url(int $isletmeId, ?string $logo = null): string
{
    $logo = trim((string) $logo);
    if ($logo !== '') {
        if (preg_match('#^https?://#i', $logo)) {
            return $logo;
        }
        return url('/' . ltrim($logo, '/'));
    }

    return 'https://picsum.photos/seed/hg-biz-' . max(1, $isletmeId) . '/240/240';
}

/**
 * İşletme logosu yükle; başarılıysa relative path döner.
 */
function save_isletme_logo_upload(array $file, int $isletmeId): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Logo yüklenemedi.');
    }
    if (($file['size'] ?? 0) > 3 * 1024 * 1024) {
        throw new RuntimeException('Logo en fazla 3 MB olabilir.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file((string) $file['tmp_name']) ?: '';
    $map = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];
    if (!isset($map[$mime])) {
        throw new RuntimeException('Yalnızca JPG, PNG, WEBP veya GIF yükleyebilirsin.');
    }

    $dir = __DIR__ . '/../uploads/isletmeler';
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Upload klasörü oluşturulamadı.');
    }

    $relative = 'uploads/isletmeler/' . $isletmeId . '_' . bin2hex(random_bytes(4)) . '.' . $map[$mime];
    $absolute = __DIR__ . '/../' . $relative;
    if (!move_uploaded_file((string) $file['tmp_name'], $absolute)) {
        throw new RuntimeException('Logo kaydedilemedi.');
    }

    return $relative;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals(csrf_token(), (string) $token)) {
        http_response_code(419);
        exit('Geçersiz istek (CSRF).');
    }
}

/**
 * Uygulama içi güvenli dönüş yolu (open-redirect engeli).
 */
function safe_return_to(?string $path, string $fallback = '/pages/musteri/index.php'): string
{
    $path = trim((string) $path);
    if ($path === '' || !str_starts_with($path, '/') || str_starts_with($path, '//')) {
        return $fallback;
    }
    if (preg_match('#^https?://#i', $path)) {
        return $fallback;
    }
    return $path;
}

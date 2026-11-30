<?php

declare(strict_types=1);

/**
 * KuryeGO HTTP istemcisi + yerel DB köprüsü (muhasebe / kurye ödemeleri).
 */

function kuryego_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }

    $cols = static function (PDO $pdo, string $table): array {
        try {
            $rows = $pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '``', $table) . '`')->fetchAll();
            $out = [];
            foreach ($rows as $r) {
                $out[strtolower((string) $r['Field'])] = true;
            }
            return $out;
        } catch (Throwable) {
            return [];
        }
    };

    $isletme = $cols($pdo, 'isletmeler');
    if ($isletme !== []) {
        $alters = [];
        if (!isset($isletme['kuryego_entity_id'])) {
            $alters[] = 'ADD COLUMN kuryego_entity_id INT UNSIGNED NULL DEFAULT NULL AFTER kurye_ucreti';
        }
        if (!isset($isletme['kuryego_email'])) {
            $alters[] = 'ADD COLUMN kuryego_email VARCHAR(190) NULL DEFAULT NULL';
        }
        if (!isset($isletme['kuryego_password_enc'])) {
            $alters[] = 'ADD COLUMN kuryego_password_enc TEXT NULL DEFAULT NULL';
        }
        if (!isset($isletme['kuryego_token'])) {
            $alters[] = 'ADD COLUMN kuryego_token TEXT NULL DEFAULT NULL';
        }
        if (!isset($isletme['kuryego_token_expires'])) {
            $alters[] = 'ADD COLUMN kuryego_token_expires DATETIME NULL DEFAULT NULL';
        }
        if (!isset($isletme['kuryego_status'])) {
            $alters[] = "ADD COLUMN kuryego_status VARCHAR(40) NULL DEFAULT NULL COMMENT 'pending|active|suspended|error'";
        }
        if (!isset($isletme['kuryego_kullanim'])) {
            $alters[] = 'ADD COLUMN kuryego_kullanim TINYINT(1) NOT NULL DEFAULT 1 COMMENT \'1 kullanabilir, 0 hesap durur\'';
        }
        if (!isset($isletme['owner_tc'])) {
            $alters[] = 'ADD COLUMN owner_tc VARCHAR(11) NULL DEFAULT NULL';
        }
        if (!isset($isletme['owner_first_name'])) {
            $alters[] = 'ADD COLUMN owner_first_name VARCHAR(80) NULL DEFAULT NULL';
        }
        if (!isset($isletme['owner_last_name'])) {
            $alters[] = 'ADD COLUMN owner_last_name VARCHAR(80) NULL DEFAULT NULL';
        }
        if ($alters !== []) {
            $pdo->exec('ALTER TABLE isletmeler ' . implode(', ', $alters));
        }
    }

    $siparis = $cols($pdo, 'siparisler');
    if ($siparis !== []) {
        $alters = [];
        if (!isset($siparis['kuryego_delivery_id'])) {
            $alters[] = 'ADD COLUMN kuryego_delivery_id INT UNSIGNED NULL DEFAULT NULL AFTER kurye_teslim_at';
        }
        if (!isset($siparis['kuryego_status'])) {
            $alters[] = 'ADD COLUMN kuryego_status VARCHAR(40) NULL DEFAULT NULL AFTER kuryego_delivery_id';
        }
        if (!isset($siparis['kuryego_courier_id'])) {
            $alters[] = 'ADD COLUMN kuryego_courier_id INT UNSIGNED NULL DEFAULT NULL AFTER kuryego_status';
        }
        if (!isset($siparis['kuryego_courier_name'])) {
            $alters[] = 'ADD COLUMN kuryego_courier_name VARCHAR(160) NULL DEFAULT NULL AFTER kuryego_courier_id';
        }
        if (!isset($siparis['kuryego_courier_phone'])) {
            $alters[] = 'ADD COLUMN kuryego_courier_phone VARCHAR(40) NULL DEFAULT NULL AFTER kuryego_courier_name';
        }
        if (!isset($siparis['kuryego_courier_earning'])) {
            $alters[] = 'ADD COLUMN kuryego_courier_earning DECIMAL(10,2) NULL DEFAULT NULL AFTER kuryego_courier_phone';
        }
        if (!isset($siparis['kuryego_business_fee'])) {
            $alters[] = 'ADD COLUMN kuryego_business_fee DECIMAL(10,2) NULL DEFAULT NULL AFTER kuryego_courier_earning';
        }
        if (!isset($siparis['kuryego_synced_at'])) {
            $alters[] = 'ADD COLUMN kuryego_synced_at DATETIME NULL DEFAULT NULL AFTER kuryego_business_fee';
        }
        if ($alters !== []) {
            $pdo->exec('ALTER TABLE siparisler ' . implode(', ', $alters));
        }
        try {
            $pdo->exec('CREATE INDEX idx_siparis_kuryego_delivery ON siparisler (kuryego_delivery_id)');
        } catch (Throwable) {
            // index may already exist
        }
    }

    $done = true;
}

function kuryego_secret_key(): string
{
    $app = $GLOBALS['app'] ?? [];
    $base = (string) ($app['name'] ?? 'hizligelio') . '|kuryego|' . (__DIR__);
    return hash('sha256', $base);
}

function kuryego_encrypt(string $plain): string
{
    $key = substr(kuryego_secret_key(), 0, 32);
    $iv = random_bytes(16);
    $cipher = openssl_encrypt($plain, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
    if ($cipher === false) {
        return base64_encode($plain);
    }
    return base64_encode($iv . $cipher);
}

function kuryego_decrypt(string $enc): string
{
    $raw = base64_decode($enc, true);
    if ($raw === false || strlen($raw) < 17) {
        return $enc;
    }
    $key = substr(kuryego_secret_key(), 0, 32);
    $iv = substr($raw, 0, 16);
    $cipher = substr($raw, 16);
    $plain = openssl_decrypt($cipher, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
    return $plain !== false ? $plain : '';
}

/**
 * @return array{ok:bool,status:int,data:?array,error:?string,code:?string,raw:string}
 */
function kuryego_http(
    string $method,
    string $path,
    ?array $body = null,
    ?string $token = null,
    bool $multipart = false,
    array $files = [],
    array $extraHeaders = []
): array {
    if ((bool) kuryego_config('mock', false)) {
        return [
            'ok' => true,
            'status' => 200,
            'data' => ['mock' => true, 'id' => 1, 'token' => 'mock-token', 'entity_id' => 1, 'status' => 'pending'],
            'error' => null,
            'code' => null,
            'raw' => '',
        ];
    }

    $base = rtrim((string) kuryego_config('base_url', ''), '/') . '/';
    $url = $base . ltrim($path, '/');
    $timeout = (int) kuryego_config('timeout', 20);

    $headers = [
        'Accept: application/json',
    ];
    if ($token) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    foreach ($extraHeaders as $header) {
        if (is_string($header) && $header !== '') {
            $headers[] = $header;
        }
    }

    $ch = curl_init($url);
    if ($ch === false) {
        return ['ok' => false, 'status' => 0, 'data' => null, 'error' => 'cURL başlatılamadı', 'code' => 'CURL', 'raw' => ''];
    }

    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
        CURLOPT_HTTPHEADER => $headers,
    ];

    if ($multipart) {
        $payload = $body ?? [];
        foreach ($files as $field => $absPath) {
            if (!is_string($absPath) || $absPath === '' || !is_file($absPath)) {
                continue;
            }
            $mime = mime_content_type($absPath) ?: 'application/octet-stream';
            $payload[$field] = new CURLFile($absPath, $mime, basename($absPath));
        }
        $opts[CURLOPT_POSTFIELDS] = $payload;
        // multipart: Content-Type'ı curl belirler
    } elseif ($body !== null) {
        $json = json_encode($body, JSON_UNESCAPED_UNICODE);
        $headers[] = 'Content-Type: application/json';
        $opts[CURLOPT_HTTPHEADER] = $headers;
        $opts[CURLOPT_POSTFIELDS] = $json;
    }

    curl_setopt_array($ch, $opts);
    $raw = (string) curl_exec($ch);
    $errno = curl_errno($ch);
    $err = $errno ? curl_error($ch) : null;
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($errno) {
        return ['ok' => false, 'status' => 0, 'data' => null, 'error' => $err ?: 'Bağlantı hatası', 'code' => 'NETWORK', 'raw' => $raw];
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return ['ok' => false, 'status' => $status, 'data' => null, 'error' => 'Geçersiz JSON yanıt', 'code' => 'BAD_JSON', 'raw' => $raw];
    }

    $ok = !empty($decoded['ok']);
    return [
        'ok' => $ok,
        'status' => $status,
        'data' => is_array($decoded['data'] ?? null) ? $decoded['data'] : $decoded,
        'error' => isset($decoded['error']) ? (string) $decoded['error'] : ($ok ? null : 'İstek başarısız'),
        'code' => isset($decoded['code']) ? (string) $decoded['code'] : null,
        'raw' => $raw,
    ];
}

/**
 * HızlıGelio işletme kaydı → KuryeGO isyeri oluştur (multipart).
 *
 * @param array{
 *   company_name:string,
 *   tax_number:string,
 *   address:string,
 *   owner_first_name:string,
 *   owner_last_name:string,
 *   owner_tc:string,
 *   owner_email:string,
 *   password:string,
 *   phone_mobile:string
 * } $fields
 * @return array{ok:bool,entity_id:?int,token:?string,status:?string,error:?string}
 */
function kuryego_register_business(array $fields, string $logoAbsolutePath): array
{
    if ((bool) kuryego_config('mock', false)) {
        return [
            'ok' => true,
            'entity_id' => 1,
            'token' => 'mock-token',
            'status' => 'pending',
            'error' => null,
        ];
    }

    if ($logoAbsolutePath === '' || !is_file($logoAbsolutePath)) {
        return ['ok' => false, 'entity_id' => null, 'token' => null, 'status' => null, 'error' => 'Logo dosyası gerekli'];
    }

    $body = [
        'account_type' => 'isyeri',
        'company_name' => (string) $fields['company_name'],
        'tax_number' => (string) $fields['tax_number'],
        'address' => (string) $fields['address'],
        'owner_first_name' => (string) $fields['owner_first_name'],
        'owner_last_name' => (string) $fields['owner_last_name'],
        'owner_tc' => (string) $fields['owner_tc'],
        'owner_email' => (string) $fields['owner_email'],
        'password' => (string) $fields['password'],
        'phone_mobile' => (string) $fields['phone_mobile'],
    ];

    $res = kuryego_http('POST', 'auth/register.php', $body, null, true, [
        'company_logo' => $logoAbsolutePath,
    ]);

    if (!$res['ok']) {
        return [
            'ok' => false,
            'entity_id' => null,
            'token' => null,
            'status' => null,
            'error' => $res['error'] ?? 'KuryeGO kayıt başarısız',
        ];
    }

    $data = $res['data'] ?? [];
    return [
        'ok' => true,
        'entity_id' => isset($data['entity_id']) ? (int) $data['entity_id'] : null,
        'token' => isset($data['token']) ? (string) $data['token'] : null,
        'status' => isset($data['status']) ? (string) $data['status'] : 'pending',
        'error' => null,
    ];
}

/**
 * Kayıt sonrası isletmeler satırına KuryeGO bilgilerini yaz.
 */
function kuryego_isletme_kayit_sonrasi(
    PDO $pdo,
    int $isletmeId,
    string $email,
    string $passwordPlain,
    array $registerResult
): void {
    kuryego_ensure_schema($pdo);
    $exp = date('Y-m-d H:i:s', time() + 89 * 86400);
    $pdo->prepare(
        'UPDATE isletmeler
         SET kuryego_email = ?,
             kuryego_password_enc = ?,
             kuryego_token = ?,
             kuryego_token_expires = ?,
             kuryego_entity_id = ?,
             kuryego_status = ?
         WHERE id = ?'
    )->execute([
        $email,
        kuryego_encrypt($passwordPlain),
        $registerResult['token'] ?? null,
        !empty($registerResult['token']) ? $exp : null,
        $registerResult['entity_id'] ?? null,
        $registerResult['status'] ?? ($registerResult['ok'] ? 'pending' : 'error'),
        $isletmeId,
    ]);
}

/**
 * @return array{ok:bool,token:?string,entity_id:?int,status:?string,error:?string}
 */
function kuryego_login(string $email, string $password): array
{
    if ((bool) kuryego_config('mock', false)) {
        return ['ok' => true, 'token' => 'mock-token', 'entity_id' => 1, 'status' => 'active', 'error' => null];
    }

    $res = kuryego_http('POST', 'auth/login.php', [
        'email' => $email,
        'password' => $password,
        'account_type' => 'isyeri',
    ]);

    if (!$res['ok']) {
        return ['ok' => false, 'token' => null, 'entity_id' => null, 'status' => null, 'error' => $res['error'] ?? 'Giriş başarısız'];
    }

    $data = $res['data'] ?? [];
    $token = (string) ($data['token'] ?? '');
    $entityId = isset($data['entity_id']) ? (int) $data['entity_id'] : (isset($data['id']) ? (int) $data['id'] : null);
    $status = isset($data['status']) ? (string) $data['status'] : (isset($data['account']['status']) ? (string) $data['account']['status'] : null);

    if ($token === '') {
        return ['ok' => false, 'token' => null, 'entity_id' => $entityId, 'status' => $status, 'error' => 'Token alınamadı'];
    }

    return ['ok' => true, 'token' => $token, 'entity_id' => $entityId, 'status' => $status, 'error' => null];
}

/**
 * @return PDO|null
 */
function kuryego_db(): ?PDO
{
    static $pdo = false;
    if ($pdo !== false) {
        return $pdo;
    }

    $cfg = kuryego_config('db', []);
    if (!is_array($cfg) || empty($cfg['enabled'])) {
        $pdo = null;
        return null;
    }

    try {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            (string) ($cfg['host'] ?? '127.0.0.1'),
            (string) ($cfg['port'] ?? '3306'),
            (string) ($cfg['name'] ?? 'kurye_system'),
            (string) ($cfg['charset'] ?? 'utf8mb4')
        );
        $pdo = new PDO($dsn, (string) ($cfg['user'] ?? 'root'), (string) ($cfg['pass'] ?? ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (Throwable) {
        $pdo = null;
    }

    return $pdo;
}

/**
 * İşletmenin KuryeGO token'ını yükle / gerekirse yenile.
 *
 * @return array{ok:bool,token:?string,error:?string,row:?array}
 */
function kuryego_isletme_token(PDO $pdo, int $isletmeId): array
{
    kuryego_ensure_schema($pdo);
    $stmt = $pdo->prepare(
        'SELECT id, kuryego_entity_id, kuryego_email, kuryego_password_enc, kuryego_token,
                kuryego_token_expires, kuryego_status
         FROM isletmeler WHERE id = ? LIMIT 1'
    );
    $stmt->execute([$isletmeId]);
    $row = $stmt->fetch();
    if (!$row) {
        return ['ok' => false, 'token' => null, 'error' => 'İşletme bulunamadı', 'row' => null];
    }

    $token = trim((string) ($row['kuryego_token'] ?? ''));
    $expires = (string) ($row['kuryego_token_expires'] ?? '');
    $valid = $token !== '' && ($expires === '' || strtotime($expires) > time() + 60);
    if ($valid) {
        return ['ok' => true, 'token' => $token, 'error' => null, 'row' => $row];
    }

    $email = trim((string) ($row['kuryego_email'] ?? ''));
    $passEnc = (string) ($row['kuryego_password_enc'] ?? '');
    if ($email === '' || $passEnc === '') {
        return ['ok' => false, 'token' => null, 'error' => 'KuryeGO hesabı bağlı değil. Yönetim panelinden bağlayın.', 'row' => $row];
    }

    $login = kuryego_login($email, kuryego_decrypt($passEnc));
    if (!$login['ok'] || !$login['token']) {
        $pdo->prepare("UPDATE isletmeler SET kuryego_status = 'error' WHERE id = ?")->execute([$isletmeId]);
        return ['ok' => false, 'token' => null, 'error' => $login['error'] ?? 'KuryeGO girişi başarısız', 'row' => $row];
    }

    $exp = date('Y-m-d H:i:s', time() + 89 * 86400);
    $pdo->prepare(
        'UPDATE isletmeler
         SET kuryego_token = ?, kuryego_token_expires = ?, kuryego_entity_id = COALESCE(?, kuryego_entity_id),
             kuryego_status = COALESCE(?, kuryego_status, \'active\')
         WHERE id = ?'
    )->execute([
        $login['token'],
        $exp,
        $login['entity_id'],
        $login['status'],
        $isletmeId,
    ]);

    $row['kuryego_token'] = $login['token'];
    $row['kuryego_token_expires'] = $exp;
    if ($login['entity_id']) {
        $row['kuryego_entity_id'] = $login['entity_id'];
    }
    $row['kuryego_status'] = $login['status'] ?? 'active';

    return ['ok' => true, 'token' => $login['token'], 'error' => null, 'row' => $row];
}

/**
 * @return array{ok:bool,error:?string}
 */
function kuryego_isletme_bagla(PDO $pdo, int $isletmeId, string $email, string $password): array
{
    kuryego_ensure_schema($pdo);
    $login = kuryego_login($email, $password);
    if (!$login['ok'] || !$login['token']) {
        return ['ok' => false, 'error' => $login['error'] ?? 'Giriş başarısız'];
    }

    $exp = date('Y-m-d H:i:s', time() + 89 * 86400);
    $pdo->prepare(
        'UPDATE isletmeler
         SET kuryego_email = ?, kuryego_password_enc = ?, kuryego_token = ?, kuryego_token_expires = ?,
             kuryego_entity_id = ?, kuryego_status = ?
         WHERE id = ?'
    )->execute([
        $email,
        kuryego_encrypt($password),
        $login['token'],
        $exp,
        $login['entity_id'],
        $login['status'] ?? 'active',
        $isletmeId,
    ]);

    return ['ok' => true, 'error' => null];
}

/**
 * Yönetim panelinden tek tık: işletmenin kayıtlı bilgileriyle KuryeGO işyeri hesabı açar.
 *
 * @return array{ok:bool,error:?string}
 */
function kuryego_isletme_otomatik_bagla(PDO $pdo, int $isletmeId): array
{
    kuryego_ensure_schema($pdo);
    $stmt = $pdo->prepare(
        'SELECT i.*, k.email AS hesap_email, k.telefon AS hesap_telefon
         FROM isletmeler i
         JOIN kullanicilar k ON k.id = i.kullanici_id
         WHERE i.id = ?
         LIMIT 1'
    );
    $stmt->execute([$isletmeId]);
    $row = $stmt->fetch();
    if (!$row) {
        return ['ok' => false, 'error' => 'İşletme bulunamadı'];
    }
    if (!empty($row['kuryego_entity_id'])) {
        return ['ok' => false, 'error' => 'Bu işletme zaten KuryeGO hesabına bağlı'];
    }

    $email = strtolower(trim((string) ($row['hesap_email'] ?? '')));
    $first = trim((string) ($row['owner_first_name'] ?? ''));
    $last = trim((string) ($row['owner_last_name'] ?? ''));
    if ($first === '' || $last === '') {
        $parcalar = preg_split('/\s+/u', trim((string) ($row['yetkili_ad'] ?? ''))) ?: [];
        $parcalar = array_values(array_filter($parcalar, static fn ($p): bool => $p !== ''));
        if ($first === '') {
            $first = (string) ($parcalar[0] ?? '');
        }
        if ($last === '') {
            $last = count($parcalar) > 1 ? implode(' ', array_slice($parcalar, 1)) : 'Yetkili';
        }
    }
    $adresParca = array_values(array_filter([
        trim((string) ($row['adres'] ?? '')),
        trim((string) ($row['mahalle'] ?? '')),
        trim((string) ($row['ilce'] ?? '')),
        trim((string) ($row['il'] ?? '')),
    ], static fn (string $p): bool => $p !== ''));
    $address = implode(', ', $adresParca);
    $phone = preg_replace('/\D+/', '', (string) ($row['hesap_telefon'] ?? '')) ?? '';

    if (trim((string) $row['isletme_adi']) === '' || $email === '' || $first === '' || $address === '') {
        return ['ok' => false, 'error' => 'Bağlamak için işletme adı, yetkili, e-posta ve adres dolu olmalı'];
    }

    $password = bin2hex(random_bytes(8));
    $tax = preg_replace('/\D+/', '', (string) ($row['vergi_no'] ?? '')) ?? '';
    $tc = preg_replace('/\D+/', '', (string) ($row['owner_tc'] ?? '')) ?? '';
    $body = [
        'company_name' => (string) $row['isletme_adi'],
        'address' => $address,
        'owner_first_name' => $first,
        'owner_last_name' => $last,
        'owner_email' => $email,
        'password' => $password,
        'phone_mobile' => $phone,
        'tax_number' => strlen($tax) === 10 ? $tax : '',
        'owner_tc' => strlen($tc) === 11 ? $tc : '',
    ];

    $logoAbs = '';
    $logoRel = trim((string) ($row['logo'] ?? ''));
    if ($logoRel !== '' && !preg_match('#^https?://#i', $logoRel)) {
        $candidate = dirname(__DIR__) . '/' . ltrim($logoRel, '/');
        if (is_file($candidate)) {
            $logoAbs = $candidate;
        }
    }

    $partnerKey = (string) kuryego_config('partner_key', '');
    $res = kuryego_http(
        'POST',
        'partner/provision-business.php',
        $body,
        null,
        $logoAbs !== '',
        $logoAbs !== '' ? ['company_logo' => $logoAbs] : [],
        ['X-Partner-Key: ' . $partnerKey]
    );

    if (!$res['ok']) {
        return ['ok' => false, 'error' => $res['error'] ?? 'KuryeGO hesabı açılamadı'];
    }

    $data = $res['data'] ?? [];
    kuryego_isletme_kayit_sonrasi($pdo, $isletmeId, $email, $password, [
        'ok' => true,
        'entity_id' => isset($data['entity_id']) ? (int) $data['entity_id'] : null,
        'token' => isset($data['token']) ? (string) $data['token'] : null,
        'status' => isset($data['status']) ? (string) $data['status'] : 'active',
    ]);

    return ['ok' => true, 'error' => null];
}

/**
 * @param array<string,mixed> $siparis
 * @param array<string,mixed> $isletme
 * @return array{ok:bool,delivery_id:?int,error:?string}
 */
function kuryego_create_delivery_for_siparis(PDO $pdo, array $siparis, array $isletme): array
{
    kuryego_ensure_schema($pdo);
    $isletmeId = (int) ($isletme['id'] ?? $siparis['isletme_id'] ?? 0);

    if ((bool) kuryego_config('mock', false)) {
        $fakeId = 900000 + (int) ($siparis['id'] ?? 0);
        return ['ok' => true, 'delivery_id' => $fakeId, 'error' => null];
    }

    if ($isletmeId > 0 && !kuryego_kullanim_acik($pdo, $isletmeId)) {
        return ['ok' => false, 'delivery_id' => null, 'error' => kuryego_kullanim_kapali_mesaj()];
    }

    $auth = kuryego_isletme_token($pdo, $isletmeId);
    if (!$auth['ok'] || !$auth['token']) {
        return ['ok' => false, 'delivery_id' => null, 'error' => $auth['error'] ?? 'Token yok'];
    }

    $il = trim((string) ($siparis['teslimat_il'] ?? $isletme['il'] ?? ''));
    $ilce = trim((string) ($siparis['teslimat_ilce'] ?? $isletme['ilce'] ?? ''));
    $mahalle = trim((string) ($siparis['teslimat_mahalle'] ?? $isletme['mahalle'] ?? ''));
    $adres = trim((string) ($siparis['teslimat_adresi'] ?? ''));

    // Adres tek alanda geliyorsa parçalamaya çalış
    if ($il === '' || $ilce === '') {
        $parts = array_map('trim', preg_split('/\s*[|,\/]\s*|\s+-\s+/', $adres) ?: []);
        if ($il === '' && isset($parts[0])) {
            $il = $parts[0];
        }
        if ($ilce === '' && isset($parts[1])) {
            $ilce = $parts[1];
        }
        if ($mahalle === '' && isset($parts[2])) {
            $mahalle = $parts[2];
        }
    }
    if ($mahalle === '') {
        $mahalle = 'Merkez';
    }
    if ($il === '' || strlen($il) < 2) {
        $il = (string) ($isletme['il'] ?? 'Bursa');
    }
    if ($ilce === '' || strlen($ilce) < 2) {
        $ilce = (string) ($isletme['ilce'] ?? 'Merkez');
    }

    $phone = (string) ($siparis['musteri_telefon'] ?? $siparis['telefon'] ?? '');
    $note = (string) ($siparis['paket_ozet'] ?? $siparis['notlar'] ?? ('HG sipariş #' . (int) ($siparis['id'] ?? 0)));

    $pickupParts = array_filter([
        (string) ($isletme['il'] ?? ''),
        (string) ($isletme['ilce'] ?? ''),
        (string) ($isletme['mahalle'] ?? ''),
        (string) ($isletme['adres'] ?? ''),
    ]);
    $pickup = implode(', ', $pickupParts);

    $body = [
        'delivery_city' => $il,
        'delivery_district' => $ilce,
        'delivery_neighborhood' => $mahalle,
        'delivery_street' => '',
        'delivery_address' => $adres !== '' ? $adres : ($mahalle . ', ' . $ilce . ', ' . $il),
        'pickup_address' => $pickup,
        'customer_phone' => $phone,
        'package_note' => mb_substr($note, 0, 800),
        'package_quantity' => 1,
    ];

    $res = kuryego_http('POST', 'business/deliveries.php', $body, $auth['token']);
    if (!$res['ok']) {
        return ['ok' => false, 'delivery_id' => null, 'error' => $res['error'] ?? 'Teslimat oluşturulamadı'];
    }

    $deliveryId = (int) ($res['data']['id'] ?? $res['data']['delivery']['id'] ?? 0);
    if ($deliveryId < 1) {
        return ['ok' => false, 'delivery_id' => null, 'error' => 'KuryeGO delivery id alınamadı'];
    }

    return ['ok' => true, 'delivery_id' => $deliveryId, 'error' => null];
}

/**
 * Tek teslimat detayını KuryeGO'dan çek.
 *
 * @return array{ok:bool,delivery:?array,events:list,error:?string}
 */
function kuryego_get_delivery(PDO $pdo, int $isletmeId, int $deliveryId): array
{
    $auth = kuryego_isletme_token($pdo, $isletmeId);
    if (!$auth['ok'] || !$auth['token']) {
        return ['ok' => false, 'delivery' => null, 'events' => [], 'error' => $auth['error']];
    }

    $res = kuryego_http('GET', 'business/deliveries.php?id=' . $deliveryId, null, $auth['token']);
    if (!$res['ok']) {
        return ['ok' => false, 'delivery' => null, 'events' => [], 'error' => $res['error']];
    }

    $delivery = $res['data']['delivery'] ?? $res['data'] ?? null;
    $events = $res['data']['events'] ?? [];
    return [
        'ok' => is_array($delivery),
        'delivery' => is_array($delivery) ? $delivery : null,
        'events' => is_array($events) ? $events : [],
        'error' => is_array($delivery) ? null : 'Detay yok',
    ];
}

/**
 * KuryeGO durumunu HG siparişine uygula; ücretleri DB köprüsünden zenginleştir.
 *
 * @return array{ok:bool,changed:bool,error:?string}
 */
function kuryego_sync_siparis(PDO $pdo, int $siparisId): array
{
    kuryego_ensure_schema($pdo);
    $stmt = $pdo->prepare(
        'SELECT s.*, i.il, i.ilce, i.mahalle, i.adres
         FROM siparisler s
         JOIN isletmeler i ON i.id = s.isletme_id
         WHERE s.id = ? LIMIT 1'
    );
    $stmt->execute([$siparisId]);
    $s = $stmt->fetch();
    if (!$s) {
        return ['ok' => false, 'changed' => false, 'error' => 'Sipariş yok'];
    }

    $deliveryId = (int) ($s['kuryego_delivery_id'] ?? 0);
    if ($deliveryId < 1) {
        return ['ok' => false, 'changed' => false, 'error' => 'KuryeGO delivery bağlı değil'];
    }

    $detail = kuryego_get_delivery($pdo, (int) $s['isletme_id'], $deliveryId);
    if (!$detail['ok'] || !$detail['delivery']) {
        // API başarısızsa doğrudan DB köprüsü dene
        $kg = kuryego_db_delivery($deliveryId);
        if (!$kg) {
            return ['ok' => false, 'changed' => false, 'error' => $detail['error'] ?? 'Sync başarısız'];
        }
        $d = $kg;
    } else {
        $d = $detail['delivery'];
        $kg = kuryego_db_delivery($deliveryId);
        if ($kg) {
            if (!isset($d['courier_earning_try']) && isset($kg['courier_earning_try'])) {
                $d['courier_earning_try'] = $kg['courier_earning_try'];
            }
            if (!isset($d['business_fee_try']) && isset($kg['business_fee_try'])) {
                $d['business_fee_try'] = $kg['business_fee_try'];
            }
            if (empty($d['courier_name']) && !empty($kg['courier_name'])) {
                $d['courier_name'] = $kg['courier_name'];
                $d['courier_phone'] = $kg['courier_phone'] ?? null;
                $d['courier_id'] = $kg['courier_id'] ?? null;
            }
        }
    }

    $status = (string) ($d['status'] ?? '');
    $courierId = isset($d['courier_id']) ? (int) $d['courier_id'] : null;
    $courierName = isset($d['courier_name']) ? (string) $d['courier_name'] : null;
    $courierPhone = isset($d['courier_phone']) ? (string) $d['courier_phone'] : null;
    $earning = isset($d['courier_earning_try']) ? round((float) $d['courier_earning_try'], 2) : null;
    $fee = isset($d['business_fee_try']) ? round((float) $d['business_fee_try'], 2) : null;

    $hgDurum = (string) $s['durum'];
    $newDurum = $hgDurum;
    $setAlindi = false;
    $setTeslim = false;

    if ($status === 'picked_up' && !in_array($hgDurum, ['yolda', 'teslim', 'iptal'], true)) {
        $newDurum = 'yolda';
        $setAlindi = true;
    } elseif ($status === 'delivered' && $hgDurum !== 'teslim' && $hgDurum !== 'iptal') {
        $newDurum = 'teslim';
        $setTeslim = true;
        if (empty($s['kurye_alindi_at'])) {
            $setAlindi = true;
        }
    } elseif ($status === 'cancelled' && $hgDurum !== 'iptal' && $hgDurum !== 'teslim') {
        $newDurum = 'iptal';
    }

    $sql = 'UPDATE siparisler SET
              kuryego_status = ?,
              kuryego_courier_id = ?,
              kuryego_courier_name = ?,
              kuryego_courier_phone = ?,
              kuryego_courier_earning = ?,
              kuryego_business_fee = ?,
              kuryego_synced_at = NOW(),
              durum = ?';
    $params = [
        $status !== '' ? $status : null,
        $courierId ?: null,
        $courierName,
        $courierPhone,
        $earning,
        $fee,
        $newDurum,
    ];

    if ($setAlindi) {
        $sql .= ', kurye_alindi_at = COALESCE(kurye_alindi_at, NOW())';
    }
    if ($setTeslim) {
        $sql .= ', kurye_teslim_at = COALESCE(kurye_teslim_at, NOW())';
    }
    $sql .= ' WHERE id = ?';
    $params[] = $siparisId;

    $pdo->prepare($sql)->execute($params);

    return ['ok' => true, 'changed' => $newDurum !== $hgDurum || $status !== (string) ($s['kuryego_status'] ?? ''), 'error' => null];
}

/**
 * KuryeGO DB'den tek delivery + ücretler.
 *
 * @return array<string,mixed>|null
 */
function kuryego_db_delivery(int $deliveryId): ?array
{
    $kg = kuryego_db();
    if (!$kg || $deliveryId < 1) {
        return null;
    }

    try {
        require_once dirname(__DIR__, 2) . '/kuryego/includes/courier_delivery_earnings.php';
        require_once dirname(__DIR__, 2) . '/kuryego/includes/business_request_fees.php';
        $earnSql = cde_sql_earning_try_total_for_dr();
        $feeSql = brf_sql_fee_try_total_for_dr();
        $st = $kg->prepare(
            "SELECT dr.id, dr.status, dr.business_id, dr.courier_id, dr.package_quantity,
                    dr.payment_method, dr.created_at, dr.updated_at,
                    dr.courier_payout_paid_try, dr.courier_payout_paid_at,
                    dr.business_fee_collected_try, dr.business_fee_collected_at,
                    c.full_name AS courier_name, c.phone AS courier_phone,
                    b.company_name,
                    ({$earnSql}) AS courier_earning_try,
                    ({$feeSql}) AS business_fee_try
             FROM delivery_requests dr
             LEFT JOIN couriers c ON c.id = dr.courier_id
             LEFT JOIN businesses b ON b.id = dr.business_id
             WHERE dr.id = ?
             LIMIT 1"
        );
        $st->execute([$deliveryId]);
        $row = $st->fetch();
        return $row ?: null;
    } catch (Throwable) {
        // KuryeGO include yolu yoksa sade sorgu
        try {
            $st = $kg->prepare(
                'SELECT dr.id, dr.status, dr.business_id, dr.courier_id, dr.package_quantity,
                        dr.payment_method, dr.created_at, dr.updated_at,
                        dr.courier_payout_paid_try, dr.courier_payout_paid_at,
                        c.full_name AS courier_name, c.phone AS courier_phone,
                        b.company_name
                 FROM delivery_requests dr
                 LEFT JOIN couriers c ON c.id = dr.courier_id
                 LEFT JOIN businesses b ON b.id = dr.business_id
                 WHERE dr.id = ? LIMIT 1'
            );
            $st->execute([$deliveryId]);
            return $st->fetch() ?: null;
        } catch (Throwable) {
            return null;
        }
    }
}

/**
 * Yönetim muhasebe: KuryeGO teslimatlarından kurye ödemeleri.
 *
 * @return array{
 *   ok:bool,
 *   error:?string,
 *   toplam_kazanc:float,
 *   toplam_odenen:float,
 *   toplam_kalan:float,
 *   satirlar:list<array<string,mixed>>,
 *   kuryeler:list<array<string,mixed>>
 * }
 */
function yonetim_kuryego_kurye_odemeleri(?int $limit = 200): array
{
    $empty = [
        'ok' => false,
        'error' => null,
        'toplam_kazanc' => 0.0,
        'toplam_odenen' => 0.0,
        'toplam_kalan' => 0.0,
        'satirlar' => [],
        'kuryeler' => [],
    ];

    $kg = kuryego_db();
    if (!$kg) {
        $empty['error'] = 'KuryeGO veritabanına bağlanılamadı. config/kuryego.php → db ayarlarını kontrol edin.';
        return $empty;
    }

    try {
        $earnInclude = dirname(__DIR__, 2) . '/kuryego/includes/courier_delivery_earnings.php';
        $feeInclude = dirname(__DIR__, 2) . '/kuryego/includes/business_request_fees.php';
        if (!is_file($earnInclude)) {
            $empty['error'] = 'KuryeGO include dosyaları bulunamadı: ' . $earnInclude;
            return $empty;
        }
        require_once $earnInclude;
        require_once $feeInclude;
        $earnSql = cde_sql_earning_try_total_for_dr();
        $feeSql = brf_sql_fee_try_total_for_dr();
        $lim = max(1, min(500, $limit ?? 200));

        $sql = "SELECT dr.id AS delivery_id, dr.status, dr.package_quantity, dr.created_at, dr.updated_at,
                       dr.courier_id, c.full_name AS courier_name, c.phone AS courier_phone,
                       dr.business_id, b.company_name,
                       ({$earnSql}) AS courier_earning_try,
                       ({$feeSql}) AS business_fee_try,
                       COALESCE(dr.courier_payout_paid_try, 0) AS paid_try,
                       dr.courier_payout_paid_at
                FROM delivery_requests dr
                LEFT JOIN couriers c ON c.id = dr.courier_id
                LEFT JOIN businesses b ON b.id = dr.business_id
                WHERE dr.status = 'delivered' AND dr.courier_id IS NOT NULL
                ORDER BY dr.updated_at DESC, dr.id DESC
                LIMIT {$lim}";
        $rows = $kg->query($sql)->fetchAll();
    } catch (Throwable $e) {
        $empty['error'] = $e->getMessage();
        return $empty;
    }

    $satirlar = [];
    $byCourier = [];
    $toplamKazanc = 0.0;
    $toplamOdenen = 0.0;

    foreach ($rows as $r) {
        $kazanc = round((float) ($r['courier_earning_try'] ?? 0), 2);
        $odenen = round((float) ($r['paid_try'] ?? 0), 2);
        $kalan = max(0.0, round($kazanc - $odenen, 2));
        $cid = (int) ($r['courier_id'] ?? 0);

        $satirlar[] = [
            'delivery_id' => (int) $r['delivery_id'],
            'courier_id' => $cid,
            'courier_name' => (string) ($r['courier_name'] ?? '—'),
            'courier_phone' => (string) ($r['courier_phone'] ?? ''),
            'business_id' => (int) ($r['business_id'] ?? 0),
            'company_name' => (string) ($r['company_name'] ?? '—'),
            'package_quantity' => (int) ($r['package_quantity'] ?? 1),
            'kazanc' => $kazanc,
            'odenen' => $odenen,
            'kalan' => $kalan,
            'business_fee' => round((float) ($r['business_fee_try'] ?? 0), 2),
            'tarih' => (string) ($r['updated_at'] ?? $r['created_at'] ?? ''),
            'paid_at' => $r['courier_payout_paid_at'] ?? null,
        ];

        if (!isset($byCourier[$cid])) {
            $byCourier[$cid] = [
                'courier_id' => $cid,
                'courier_name' => (string) ($r['courier_name'] ?? '—'),
                'courier_phone' => (string) ($r['courier_phone'] ?? ''),
                'adet' => 0,
                'kazanc' => 0.0,
                'odenen' => 0.0,
                'kalan' => 0.0,
            ];
        }
        $byCourier[$cid]['adet']++;
        $byCourier[$cid]['kazanc'] += $kazanc;
        $byCourier[$cid]['odenen'] += $odenen;
        $byCourier[$cid]['kalan'] += $kalan;

        $toplamKazanc += $kazanc;
        $toplamOdenen += $odenen;
    }

    $kuryeler = array_values($byCourier);
    foreach ($kuryeler as &$k) {
        $k['kazanc'] = round((float) $k['kazanc'], 2);
        $k['odenen'] = round((float) $k['odenen'], 2);
        $k['kalan'] = round((float) $k['kalan'], 2);
    }
    unset($k);
    usort($kuryeler, static fn (array $a, array $b): int => $b['kalan'] <=> $a['kalan']);

    return [
        'ok' => true,
        'error' => null,
        'toplam_kazanc' => round($toplamKazanc, 2),
        'toplam_odenen' => round($toplamOdenen, 2),
        'toplam_kalan' => round(max(0.0, $toplamKazanc - $toplamOdenen), 2),
        'satirlar' => $satirlar,
        'kuryeler' => $kuryeler,
    ];
}

/**
 * Açık platform siparişlerini KuryeGO ile senkronize et.
 *
 * @return array{ok:int,fail:int,errors:list<string>}
 */
function kuryego_sync_open_orders(PDO $pdo, int $limit = 40): array
{
    kuryego_ensure_schema($pdo);
    $stmt = $pdo->prepare(
        "SELECT id FROM siparisler
         WHERE kuryego_delivery_id IS NOT NULL
           AND durum IN ('hazirlaniyor', 'beklemede', 'yolda')
         ORDER BY updated_at DESC
         LIMIT ?"
    );
    $stmt->bindValue(1, max(1, min(100, $limit)), PDO::PARAM_INT);
    $stmt->execute();
    $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $ok = 0;
    $fail = 0;
    $errors = [];
    foreach ($ids as $id) {
        $r = kuryego_sync_siparis($pdo, (int) $id);
        if ($r['ok']) {
            $ok++;
        } else {
            $fail++;
            if ($r['error']) {
                $errors[] = '#' . $id . ': ' . $r['error'];
            }
        }
    }

    return ['ok' => $ok, 'fail' => $fail, 'errors' => $errors];
}

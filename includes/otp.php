<?php

declare(strict_types=1);

function otp_config(?string $key = null, mixed $default = null): mixed
{
    static $config;
    if ($config === null) {
        $config = require __DIR__ . '/../config/otp.php';
    }
    if ($key === null) {
        return $config;
    }
    $parts = explode('.', $key);
    $value = $config;
    foreach ($parts as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

function otp_is_enabled(): bool
{
    return (bool) otp_config('enabled', false);
}

function otp_generate_code(int $length = 6): string
{
    $max = (10 ** $length) - 1;
    return str_pad((string) random_int(0, $max), $length, '0', STR_PAD_LEFT);
}

function otp_mask_target(string $kanal, string $hedef): string
{
    if ($kanal === 'email') {
        $parts = explode('@', $hedef, 2);
        if (count($parts) !== 2) {
            return $hedef;
        }
        $name = $parts[0];
        $visible = substr($name, 0, min(2, strlen($name)));
        return $visible . str_repeat('*', max(3, strlen($name) - 2)) . '@' . $parts[1];
    }
    $digits = normalize_phone($hedef);
    if (strlen($digits) < 7) {
        return $hedef;
    }
    return substr($digits, 0, 3) . ' *** ** ' . substr($digits, -2);
}

/**
 * @param array<string,mixed> $payload
 * @return array{ok:bool,message:string,otp_id?:int,dev_code?:string,kanal?:string,hedef_mask?:string,expires_in?:int}
 */
function otp_create_and_send(
    PDO $pdo,
    string $kanal,
    string $hedef,
    string $amac = 'giris',
    ?int $kullaniciId = null,
    array $payload = []
): array {
    $kanal = $kanal === 'sms' ? 'sms' : 'email';
    if ($kanal === 'email') {
        if (!is_valid_email_address($hedef)) {
            return ['ok' => false, 'message' => 'Geçerli bir e-posta gerekli.'];
        }
        $hedef = strtolower(trim($hedef));
    } else {
        if (!is_valid_tr_phone($hedef)) {
            return ['ok' => false, 'message' => 'Geçerli bir telefon gerekli.'];
        }
        $hedef = normalize_phone($hedef);
    }

    $resend = (int) otp_config('resend_seconds', 60);
    $son = $pdo->prepare(
        'SELECT created_at FROM dogrulama_kodlari
         WHERE kanal = ? AND hedef = ? AND amac = ? AND kullanildi = 0
         ORDER BY id DESC LIMIT 1'
    );
    $son->execute([$kanal, $hedef, $amac]);
    $sonRow = $son->fetch();
    if ($sonRow) {
        $elapsed = time() - strtotime((string) $sonRow['created_at']);
        if ($elapsed < $resend) {
            return [
                'ok' => false,
                'message' => 'Yeni kod için ' . ($resend - $elapsed) . ' sn bekleyin.',
            ];
        }
    }

    // Eski aktif kodları iptal et
    $pdo->prepare(
        'UPDATE dogrulama_kodlari SET kullanildi = 1
         WHERE kanal = ? AND hedef = ? AND amac = ? AND kullanildi = 0'
    )->execute([$kanal, $hedef, $amac]);

    $length = (int) otp_config('code_length', 6);
    $ttl = (int) otp_config('ttl_seconds', 300);
    $code = otp_generate_code($length);
    $expires = (new DateTimeImmutable('+' . $ttl . ' seconds'))->format('Y-m-d H:i:s');

    $stmt = $pdo->prepare(
        'INSERT INTO dogrulama_kodlari
         (kanal, hedef, kod_hash, amac, kullanici_id, max_deneme, payload_json, expires_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $kanal,
        $hedef,
        password_hash($code, PASSWORD_DEFAULT),
        $amac,
        $kullaniciId,
        (int) otp_config('max_attempts', 5),
        $payload ? json_encode($payload, JSON_UNESCAPED_UNICODE) : null,
        $expires,
    ]);
    $otpId = (int) $pdo->lastInsertId();

    $send = $kanal === 'email'
        ? otp_send_email($hedef, $code)
        : otp_send_sms($hedef, $code);

    if (!$send['ok']) {
        return ['ok' => false, 'message' => $send['message']];
    }

    $_SESSION['otp_pending'] = [
        'otp_id' => $otpId,
        'kanal' => $kanal,
        'hedef' => $hedef,
        'amac' => $amac,
        'kullanici_id' => $kullaniciId,
        'sent_at' => time(),
    ];

    $result = [
        'ok' => true,
        'message' => $kanal === 'email'
            ? 'Doğrulama kodu e-postana gönderildi.'
            : 'Doğrulama kodu SMS ile gönderildi.',
        'otp_id' => $otpId,
        'kanal' => $kanal,
        'hedef_mask' => otp_mask_target($kanal, $hedef),
        'expires_in' => $ttl,
    ];

    if (otp_config('dev_show_code', false)) {
        $result['dev_code'] = $code;
        $result['message'] .= ' (Geliştirme kodu: ' . $code . ')';
    }

    return $result;
}

/**
 * @return array{ok:bool,message:string,payload?:array,kullanici_id?:?int}
 */
function otp_verify(PDO $pdo, int $otpId, string $code): array
{
    $stmt = $pdo->prepare('SELECT * FROM dogrulama_kodlari WHERE id = ? LIMIT 1');
    $stmt->execute([$otpId]);
    $row = $stmt->fetch();
    if (!$row) {
        return ['ok' => false, 'message' => 'Doğrulama kaydı bulunamadı.'];
    }
    if ((int) $row['kullanildi'] === 1) {
        return ['ok' => false, 'message' => 'Bu kod zaten kullanıldı.'];
    }
    if (strtotime((string) $row['expires_at']) < time()) {
        return ['ok' => false, 'message' => 'Kodun süresi dolmuş. Yeni kod iste.'];
    }
    if ((int) $row['deneme'] >= (int) $row['max_deneme']) {
        return ['ok' => false, 'message' => 'Çok fazla hatalı deneme. Yeni kod iste.'];
    }

    $code = trim($code);
    if (!password_verify($code, (string) $row['kod_hash'])) {
        $pdo->prepare('UPDATE dogrulama_kodlari SET deneme = deneme + 1 WHERE id = ?')
            ->execute([$otpId]);
        $kalan = (int) $row['max_deneme'] - (int) $row['deneme'] - 1;
        return ['ok' => false, 'message' => 'Kod hatalı. Kalan deneme: ' . max(0, $kalan)];
    }

    $pdo->prepare('UPDATE dogrulama_kodlari SET kullanildi = 1, deneme = deneme + 1 WHERE id = ?')
        ->execute([$otpId]);

    $payload = [];
    if (!empty($row['payload_json'])) {
        $decoded = json_decode((string) $row['payload_json'], true);
        if (is_array($decoded)) {
            $payload = $decoded;
        }
    }

    unset($_SESSION['otp_pending']);

    return [
        'ok' => true,
        'message' => 'Doğrulama başarılı.',
        'payload' => $payload,
        'kullanici_id' => $row['kullanici_id'] !== null ? (int) $row['kullanici_id'] : null,
        'kanal' => (string) $row['kanal'],
        'hedef' => (string) $row['hedef'],
        'amac' => (string) $row['amac'],
    ];
}

function otp_pending(): ?array
{
    $p = $_SESSION['otp_pending'] ?? null;
    return is_array($p) ? $p : null;
}

function otp_clear_pending(): void
{
    unset($_SESSION['otp_pending'], $_SESSION['otp_auth_user']);
}

function otp_log(string $channel, string $target, string $message): void
{
    $dir = __DIR__ . '/../storage';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $line = sprintf(
        "[%s] %s → %s | %s\n",
        date('Y-m-d H:i:s'),
        strtoupper($channel),
        $target,
        $message
    );
    @file_put_contents($dir . '/otp.log', $line, FILE_APPEND);
}

/**
 * @return array{ok:bool,message:string}
 */
function otp_send_email(string $to, string $code): array
{
    $driver = (string) otp_config('email.driver', 'log');
    $from = (string) otp_config('email.from_address', 'noreply@hizligelio.local');
    $fromName = (string) otp_config('email.from_name', 'HızlıGelio');
    $subject = (string) otp_config('email.subject', 'Doğrulama kodun');
    $body = "HızlıGelio doğrulama kodun: {$code}\n\nKod 5 dakika geçerlidir.\nBu işlemi sen yapmadıysan bu mesajı yok say.";

    if ($driver === 'log') {
        otp_log('email', $to, 'KOD=' . $code);
        return ['ok' => true, 'message' => 'Log sürücüsü ile kaydedildi.'];
    }

    if ($driver === 'mail') {
        $headers = [
            'MIME-Version: 1.0',
            'Content-type: text/plain; charset=UTF-8',
            'From: ' . sprintf('%s <%s>', $fromName, $from),
        ];
        $ok = @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, implode("\r\n", $headers));
        otp_log('email', $to, $ok ? 'mail() OK KOD=' . $code : 'mail() FAIL');
        return $ok
            ? ['ok' => true, 'message' => 'E-posta gönderildi.']
            : ['ok' => false, 'message' => 'E-posta gönderilemedi. SMTP ayarlarını kontrol et.'];
    }

    if ($driver === 'smtp') {
        return otp_send_email_smtp($to, $subject, $body, $from, $fromName, $code);
    }

    return ['ok' => false, 'message' => 'Bilinmeyen e-posta sürücüsü.'];
}

/**
 * Basit SMTP (STARTTLS) — PHPMailer olmadan ücretsiz SMTP hesapları için.
 * @return array{ok:bool,message:string}
 */
function otp_send_email_smtp(
    string $to,
    string $subject,
    string $body,
    string $from,
    string $fromName,
    string $code
): array {
    $host = (string) otp_config('email.smtp.host', '');
    $port = (int) otp_config('email.smtp.port', 587);
    $user = (string) otp_config('email.smtp.username', '');
    $pass = (string) otp_config('email.smtp.password', '');
    $enc = (string) otp_config('email.smtp.encryption', 'tls');

    if ($host === '' || $user === '' || $pass === '') {
        otp_log('email', $to, 'SMTP ayarları eksik — KOD=' . $code);
        return ['ok' => false, 'message' => 'SMTP kullanıcı/şifre ayarlanmamış (config/otp.php).'];
    }

    $remote = ($enc === 'ssl' ? 'ssl://' : '') . $host;
    $fp = @fsockopen($remote, $port, $errno, $errstr, 20);
    if (!$fp) {
        otp_log('email', $to, "SMTP bağlantı hatası: $errstr");
        return ['ok' => false, 'message' => 'SMTP sunucusuna bağlanılamadı.'];
    }
    stream_set_timeout($fp, 20);

    $read = static function () use ($fp): string {
        $data = '';
        while ($line = fgets($fp, 515)) {
            $data .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        return $data;
    };
    $write = static function (string $cmd) use ($fp): void {
        fwrite($fp, $cmd . "\r\n");
    };

    $read();
    $write('EHLO hizligelio.local');
    $read();

    if ($enc === 'tls') {
        $write('STARTTLS');
        $read();
        if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            fclose($fp);
            return ['ok' => false, 'message' => 'SMTP TLS başlatılamadı.'];
        }
        $write('EHLO hizligelio.local');
        $read();
    }

    $write('AUTH LOGIN');
    $read();
    $write(base64_encode($user));
    $read();
    $write(base64_encode($pass));
    $auth = $read();
    if (!str_starts_with(trim($auth), '235')) {
        fclose($fp);
        otp_log('email', $to, 'SMTP auth fail');
        return ['ok' => false, 'message' => 'SMTP kimlik doğrulama başarısız.'];
    }

    $write('MAIL FROM:<' . $from . '>');
    $read();
    $write('RCPT TO:<' . $to . '>');
    $read();
    $write('DATA');
    $read();

    $headers = [
        'From: ' . sprintf('%s <%s>', $fromName, $from),
        'To: <' . $to . '>',
        'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ];
    $write(implode("\r\n", $headers) . "\r\n\r\n" . $body . "\r\n.");
    $dataResp = $read();
    $write('QUIT');
    fclose($fp);

    $ok = str_starts_with(trim($dataResp), '250');
    otp_log('email', $to, ($ok ? 'SMTP OK' : 'SMTP FAIL') . ' KOD=' . $code);
    return $ok
        ? ['ok' => true, 'message' => 'E-posta gönderildi.']
        : ['ok' => false, 'message' => 'SMTP e-posta gönderimi başarısız.'];
}

/**
 * @return array{ok:bool,message:string}
 */
function otp_send_sms(string $phone, string $code): array
{
    $driver = (string) otp_config('sms.driver', 'log');
    $message = "HizliGelio dogrulama kodun: {$code}. 5 dk gecerli.";

    if ($driver === 'log') {
        otp_log('sms', $phone, 'KOD=' . $code . ' | ' . $message);
        return ['ok' => true, 'message' => 'SMS log sürücüsü ile kaydedildi.'];
    }

    if ($driver === 'netgsm') {
        $user = (string) otp_config('sms.netgsm.usercode', '');
        $pass = (string) otp_config('sms.netgsm.password', '');
        $header = (string) otp_config('sms.netgsm.msgheader', 'HIZLIGELIO');
        $endpoint = (string) otp_config('sms.netgsm.endpoint', 'https://api.netgsm.com.tr/sms/send/get');

        if ($user === '' || $pass === '') {
            otp_log('sms', $phone, 'Netgsm ayarları eksik — KOD=' . $code);
            return ['ok' => false, 'message' => 'Netgsm kullanıcı bilgileri eksik (config/otp.php).'];
        }

        $gsm = ltrim(normalize_phone($phone), '0');
        $query = http_build_query([
            'usercode' => $user,
            'password' => $pass,
            'gsmno' => $gsm,
            'message' => $message,
            'msgheader' => $header,
            'dil' => 'TR',
        ]);

        $url = $endpoint . '?' . $query;
        $ctx = stream_context_create(['http' => ['timeout' => 15]]);
        $response = @file_get_contents($url, false, $ctx);
        $ok = is_string($response) && preg_match('/^(00|01|02)/', trim($response));
        otp_log('sms', $phone, 'Netgsm: ' . trim((string) $response) . ' KOD=' . $code);
        return $ok
            ? ['ok' => true, 'message' => 'SMS gönderildi.']
            : ['ok' => false, 'message' => 'SMS gönderilemedi: ' . trim((string) $response)];
    }

    return ['ok' => false, 'message' => 'Bilinmeyen SMS sürücüsü.'];
}

function otp_mark_user_verified(PDO $pdo, int $userId, string $kanal): void
{
    if ($kanal === 'sms') {
        $pdo->prepare('UPDATE kullanicilar SET telefon_dogrulandi = 1 WHERE id = ?')->execute([$userId]);
    } else {
        $pdo->prepare('UPDATE kullanicilar SET email_dogrulandi = 1 WHERE id = ?')->execute([$userId]);
    }
}

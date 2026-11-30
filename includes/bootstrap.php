<?php

declare(strict_types=1);

$app = require __DIR__ . '/../config/app.php';
$dbConfig = require __DIR__ . '/../config/database.php';

date_default_timezone_set($app['timezone']);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

try {
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $dbConfig['host'],
        $dbConfig['port'],
        $dbConfig['name'],
        $dbConfig['charset']
    );
    $pdo = new PDO($dsn, $dbConfig['user'], $dbConfig['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo '<!DOCTYPE html><html lang="tr"><head><meta charset="UTF-8"><title>Kurulum</title></head><body style="font-family:sans-serif;max-width:640px;margin:3rem auto;padding:0 1rem">';
    echo '<h1>Veritabanı bağlantısı kurulamadı</h1>';
    echo '<p>MAMP MySQL çalışıyor mu ve <code>hizligelio</code> veritabanı oluşturuldu mu kontrol edin.</p>';
    echo '<ol><li>phpMyAdmin veya MySQL ile <code>database/schema.sql</code> dosyasını çalıştırın.</li>';
    echo '<li><code>config/database.php</code> içindeki port/şifre ayarlarını kontrol edin (MAMP genelde port <strong>8889</strong>, şifre <strong>root</strong>).</li></ol>';
    echo '<pre style="background:#f5f5f5;padding:1rem;overflow:auto">' . htmlspecialchars($e->getMessage()) . '</pre>';
    echo '</body></html>';
    exit;
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/kuryego.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/locations.php';
require_once __DIR__ . '/otp.php';

$oturum = current_user();
$scriptAdi = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
if (
    $scriptAdi !== 'cikis.php'
    && $oturum
    && ($oturum['rol'] ?? '') === 'musteri'
    && musteri_hesabi_askida($pdo, (int) $oturum['id'])
) {
    logout_user();
    flash('error', 'Hesabın askıya alındı. Giriş yapamazsın.');
    redirect('/pages/musteri/index.php');
}

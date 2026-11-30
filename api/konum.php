<?php

declare(strict_types=1);

/**
 * Tarayıcı geolocation → yaklaşık adres metni (misafir ziyaretçi için).
 * GET: lat, lon
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, max-age=300');

$lat = isset($_GET['lat']) ? (float) $_GET['lat'] : null;
$lon = isset($_GET['lon']) ? (float) $_GET['lon'] : null;

if ($lat === null || $lon === null || $lat < -90 || $lat > 90 || $lon < -180 || $lon > 180) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Geçersiz konum'], JSON_UNESCAPED_UNICODE);
    exit;
}

$url = 'https://nominatim.openstreetmap.org/reverse?' . http_build_query([
    'format' => 'jsonv2',
    'lat' => $lat,
    'lon' => $lon,
    'accept-language' => 'tr',
    'zoom' => 16,
    'addressdetails' => 1,
]);

$ch = curl_init($url);
if ($ch === false) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'İstek başlatılamadı'], JSON_UNESCAPED_UNICODE);
    exit;
}

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 8,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_HTTPHEADER => [
        'Accept: application/json',
        'User-Agent: HizliGelio/1.0 (local delivery; konum)',
    ],
]);

$raw = (string) curl_exec($ch);
$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err = curl_errno($ch) ? curl_error($ch) : null;
curl_close($ch);

if ($err || $code < 200 || $code >= 300) {
    http_response_code(502);
    echo json_encode(['ok' => false, 'error' => 'Konum servisi yanıt vermedi'], JSON_UNESCAPED_UNICODE);
    exit;
}

$data = json_decode($raw, true);
if (!is_array($data)) {
    http_response_code(502);
    echo json_encode(['ok' => false, 'error' => 'Geçersiz yanıt'], JSON_UNESCAPED_UNICODE);
    exit;
}

$addr = is_array($data['address'] ?? null) ? $data['address'] : [];

$mahalle = trim((string) (
    $addr['suburb']
    ?? $addr['neighbourhood']
    ?? $addr['quarter']
    ?? $addr['city_district']
    ?? $addr['village']
    ?? ''
));
$ilce = trim((string) (
    $addr['town']
    ?? $addr['municipality']
    ?? $addr['county']
    ?? $addr['city_district']
    ?? ''
));
$il = trim((string) (
    $addr['province']
    ?? $addr['state']
    ?? $addr['region']
    ?? $addr['city']
    ?? ''
));

// Türkiye: bazen city = ilçe, state = il
if ($il === '' && isset($addr['city'])) {
    $il = trim((string) $addr['city']);
}
if ($ilce === '' && isset($addr['town'])) {
    $ilce = trim((string) $addr['town']);
}

$parts = [];
if ($mahalle !== '') {
    $parts[] = $mahalle;
}
if ($ilce !== '' && strcasecmp($ilce, $mahalle) !== 0) {
    $parts[] = $ilce;
}
if ($il !== '' && strcasecmp($il, $ilce) !== 0 && strcasecmp($il, $mahalle) !== 0) {
    $parts[] = $il;
}

$label = $parts !== [] ? implode(', ', $parts) : trim((string) ($data['display_name'] ?? ''));
if ($label === '') {
    $label = 'Konumunuz algılandı';
}

// Çok uzun display_name'i kısalt
if (function_exists('mb_strimwidth')) {
    $short = mb_strimwidth($label, 0, 48, '…', 'UTF-8');
} else {
    $short = strlen($label) > 48 ? substr($label, 0, 45) . '…' : $label;
}

echo json_encode([
    'ok' => true,
    'label' => $short,
    'label_full' => $label,
    'mahalle' => $mahalle,
    'ilce' => $ilce,
    'il' => $il,
    'lat' => $lat,
    'lon' => $lon,
], JSON_UNESCAPED_UNICODE);

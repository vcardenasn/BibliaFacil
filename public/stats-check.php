<?php
// Site Stats — diagnóstico del push al engine VCN.
// Acceso: stats-check.php?key=<SITE_STATS_KEY> (sin clave válida → 403).
// &push=1 envía un lote firmado con un evento fuera de whitelist ("__ping__"):
// el engine responde 202 con rejected:1 — confirma firma y transporte
// SIN insertar datos de prueba.

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex');

$env = static fn (string $k): string => (string) ($_ENV[$k] ?? getenv($k) ?: '');
$siteKey = $env('SITE_STATS_KEY');
$key = (string) ($_GET['key'] ?? '');

if (PHP_SAPI !== 'cli' && ($siteKey === '' || !hash_equals($siteKey, $key))) {
    http_response_code(403);
    echo json_encode(['error' => 'forbidden']);
    return;
}

$flag = in_array(strtolower($env('FF_SITE_STATS_PUSH')), ['1', 'true', 'yes', 'on'], true);
$report = [
    'ff_site_stats_push' => $env('FF_SITE_STATS_PUSH') !== '' ? $env('FF_SITE_STATS_PUSH') : '(vacío)',
    'site' => $env('SITE_STATS_SITE') !== '' ? $env('SITE_STATS_SITE') : '(vacío)',
    'url' => $env('SITE_STATS_URL') !== '' ? $env('SITE_STATS_URL') : '(vacío)',
    'key' => $siteKey !== '' ? substr($siteKey, 0, 8) . '…' : '(vacío)',
    'ip_hash_salt' => $env('IP_HASH_SALT') !== '' ? 'set' : '(vacío)',
];
$report['config_ok'] = $flag
    && $env('SITE_STATS_URL') !== ''
    && $env('SITE_STATS_SITE') !== ''
    && $siteKey !== ''
    && $env('IP_HASH_SALT') !== '';

if (isset($_GET['push']) && $siteKey !== '' && $env('SITE_STATS_URL') !== '') {
    $ts = time();
    $body = json_encode([
        'site' => $env('SITE_STATS_SITE'),
        'events' => [['event' => '__ping__']],
    ]);
    $sig = hash_hmac('sha256', $ts . '.' . $body, $siteKey);
    $ch = curl_init($env('SITE_STATS_URL'));
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'X-Site-Ts: ' . $ts,
            'X-Site-Sig: ' . $sig,
        ],
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
    ]);
    $resp = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    $decoded = is_string($resp) ? json_decode($resp, true) : null;
    $report['push_test'] = [
        'http' => $code,
        'response' => $decoded ?? $resp,
        'verdict' => $code === 202
            ? 'firma + transporte OK (el __ping__ sale rechazado, es lo esperado)'
            : ($code === 401
                ? 'SITE_STATS_KEY no registrada o distinta en el engine (SITE_STATS_KEYS)'
                : ($err !== '' ? 'conectividad: ' . $err : 'revisar engine')),
    ];
}

echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";

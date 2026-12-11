<?php
// EPIC 29 / Site Stats — beacon local: site-stats.js reporta page_leave
// (duración real + Web Vitals + sesión/adquisición). El resto de eventos
// los registra el servidor. Valida whitelist y reenvía firmado al core.
// 204 siempre; noindex; throttle 30 req/min por IP (tmp, como el cache geo).

require __DIR__ . '/../bootstrap.php';

use Biblia\Core\SiteStats;

header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');
http_response_code(204);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    return;
}

$throttleFile = sys_get_temp_dir() . '/vcn_beacon_bibliafacil.json';
$now = time();
$all = is_file($throttleFile) ? (json_decode((string) @file_get_contents($throttleFile), true) ?: []) : [];
$ipk = hash('sha256', (string) ($_ENV['IP_HASH_SALT'] ?? 'vcn') . ($_SERVER['REMOTE_ADDR'] ?? ''));
$hits = array_filter($all[$ipk] ?? [], static fn ($t) => $t > $now - 60);
if (count($hits) >= 30) {
    return;
}
$all[$ipk] = array_values([...$hits, $now]);
$all = array_slice($all, -200, null, true);
@file_put_contents($throttleFile, json_encode($all), LOCK_EX);

$payload = json_decode((string) file_get_contents('php://input'), true);
$event = is_array($payload) ? (string) ($payload['e'] ?? '') : '';
$entity = isset($payload['k']) && is_scalar($payload['k']) ? substr((string) $payload['k'], 0, 120) : null;
$sid = isset($payload['s']) && is_scalar($payload['s']) ? (string) $payload['s'] : null;
$meta = [];
if (isset($payload['m']) && is_array($payload['m'])) {
    foreach ($payload['m'] as $mk => $mv) {
        if (count($meta) >= 10) {
            break;
        }
        if (is_string($mk) && preg_match('/^[a-zA-Z0-9_]{1,40}$/', $mk) && is_scalar($mv)) {
            $meta[$mk] = substr((string) $mv, 0, 120);
        }
    }
}

// Solo señales client-only — view_page/search/cta los registra el servidor.
if (!in_array($event, ['page_leave', 'web_vital'], true)) {
    return;
}
SiteStats::recordNow($event, $entity, null, array_filter([
    'sid' => $sid,
    'meta' => $meta !== [] ? $meta : null,
], static fn ($v) => $v !== null));

<?php
// EPIC 29 / Site Stats fase 3 — backfill histórico BibliaFacil:
//   metrics_daily (agregado día/métrica/dimensión) → eventos con
//   meta.n = conteo. Solo dimensiones con valor de red: pv (pageviews),
//   ver (versión leída), cap (capítulo), search_submit, plan_open, game.
// Idempotente: origin_id = crc32(metric|dim|d) → UNIQUE(site, origin_id).
//
// Uso:
//   php scripts/backfill_site_stats.php [--dry] [--limit=N]

require_once __DIR__ . '/../bootstrap.php';

// STDERR no existe en SAPI web: redirigir a la salida HTTP.
if (PHP_SAPI !== 'cli' && !defined('STDERR')) {
    define('STDERR', fopen('php://output', 'w'));
}

if (PHP_SAPI === 'cli') {
    $args = $argv;
    $dry = in_array('--dry', $args, true);
    $limit = 0;
    foreach ($args as $a) {
        if (str_starts_with($a, '--limit=')) {
            $limit = (int) substr($a, 8);
        }
    }
} else {
    $dry = isset($_GET['dry']);
    $limit = (int) ($_GET['limit'] ?? 0);
}

$cfg = static fn (string $k): string => (string) ($_ENV[$k] ?? getenv($k) ?: '');
$url = $cfg('SITE_STATS_URL');
$site = $cfg('SITE_STATS_SITE') ?: 'bibliafacil';
$key = $cfg('SITE_STATS_KEY');
if (!$dry && ($url === '' || $key === '')) {
    fwrite(STDERR, "Falta SITE_STATS_URL/SITE_STATS_KEY en .env\n");
    exit(1);
}

$map = static function (string $metric, string $dim): ?array {
    return match ($metric) {
        'pv' => ['view_page', $dim !== '' ? $dim : 'home', 'import'],
        'cap' => ['view_entity', 'cap/' . $dim, 'import'],
        'search_submit' => ['search', 'v/' . ($dim !== '' ? $dim : 'unk'), 'import'],
        'plan_open' => ['view_entity', 'plan/' . $dim, 'import'],
        'game' => ['view_entity', 'game/' . $dim, 'import'],
        default => null,
    };
};

$pdo = Biblia\Core\Database::getPdo();
$lim = $limit > 0 ? ' LIMIT ' . $limit : '';
$rows = $pdo->query(
    "SELECT metric, dim, d, n FROM metrics_daily
     WHERE metric IN ('pv','cap','search_submit','plan_open','game')
     ORDER BY d{$lim}"
)->fetchAll(PDO::FETCH_ASSOC);

$events = [];
foreach ($rows as $r) {
    $m = $map($r['metric'], (string) $r['dim']);
    if ($m === null) {
        continue;
    }
    [$event, $ek, $ref] = $m;
    $events[] = [
        'origin_id' => sprintf('%u', crc32($r['metric'] . '|' . $r['dim'] . '|' . $r['d'])),
        'event' => $event,
        'entity_key' => $ek,
        'ref' => $ref,
        'tenant' => null,
        'value' => null,
        'meta' => ['n' => (int) $r['n'], 'd' => (string) $r['d']],
        'device' => null,
        'ip_hash' => null,
        'event_at' => gmdate('Y-m-d H:i:s', strtotime($r['d'] . ' 12:00:00')),
    ];
}

$total = array_sum(array_map(static fn ($e) => $e['meta']['n'], $events));
echo count($events) . " agregados a importar ({$total} ocurrencias)\n";
if ($dry) {
    exit(0);
}

$tot = ['accepted' => 0, 'skipped' => 0, 'rejected' => 0];
foreach (array_chunk($events, 40) as $i => $batch) {
    $body = json_encode(['site' => $site, 'events' => $batch], JSON_UNESCAPED_SLASHES);
    $ts = time();
    $sig = hash_hmac('sha256', $ts . '.' . $body, $key);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Site-Ts: ' . $ts, 'X-Site-Sig: ' . $sig],
        CURLOPT_TIMEOUT => 10,
        CURLOPT_RETURNTRANSFER => true,
    ]);
    $resp = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $data = json_decode((string) $resp, true) ?: [];
    foreach ($tot as $k => $v) {
        $tot[$k] += (int) ($data[$k] ?? 0);
    }
    echo 'lote ' . ($i + 1) . ': HTTP ' . $code . ' ' . $resp . "\n";
    if ($code === 401) {
        fwrite(STDERR, "401 — clave no reconocida en SITE_STATS_KEYS del engine\n");
        exit(1);
    }
}
echo 'Total: ' . json_encode($tot) . "\n";

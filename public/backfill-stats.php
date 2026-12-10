<?php
// EPIC 29 / Site Stats fase 3 — wrapper web del backfill histórico.
// Solo corre con ?key=<SITE_STATS_KEY>; ?dry=1 previsualiza, ?limit=N limita.
// TEMPORAL — borrar cuando el histórico esté importado.

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex');

$expected = (string) ($_ENV['SITE_STATS_KEY'] ?? getenv('SITE_STATS_KEY') ?: '');
if ($expected === '' || !hash_equals($expected, (string) ($_GET['key'] ?? ''))) {
    http_response_code(403);
    echo "forbidden\n";
    exit;
}

echo "backfill " . (isset($_GET['dry']) ? '(dry-run)' : '(import)') . " — " . date('Y-m-d H:i:s') . "\n\n";
require_once __DIR__ . '/../scripts/backfill_site_stats.php';

<?php
// Geo — país del visitante y geo-gate de operación.
//
// country(): ISO 3166-1 alfa-2 resolviendo en cadena:
//   1) headers del servidor (mod_geoip GEOIP_COUNTRY_CODE, Cloudflare
//      CF-IPCountry) — costo cero si el host los provee;
//   2) lookup externo ipwho.is con cache /24 en tmp (7 días), timeout
//      duro 1.5 s — igual que el beacon, nunca cuelga al visitante.
//   null si nada resolvió: TODO el consumo es fail-open.
// Env: GEO_LOOKUP=0 apaga el paso externo; GEO_ALLOWED="MX,US" lista.
//
// gate(): 451 a visitantes fuera de países operados. Exentos: bots de
// buscadores/redes (Google rastrea desde EE.UU. — bloquearlo saca el
// sitio del índice y rompe los previews de WhatsApp/Facebook), rutas
// de máquina (api, webhooks, checks, beacon) y assets estáticos.

namespace Biblia\Core;

final class Geo
{
    private static bool $resolved = false;
    private static ?string $country = null;

    public static function country(): ?string
    {
        if (self::$resolved) {
            return self::$country;
        }
        self::$resolved = true;
        foreach (['GEOIP_COUNTRY_CODE', 'HTTP_CF_IPCOUNTRY'] as $k) {
            $v = strtoupper(trim((string) ($_SERVER[$k] ?? '')));
            if (preg_match('/^[A-Z]{2}$/', $v) && !in_array($v, ['XX', 'A1', 'A2', 'O1', 'T1'], true)) {
                return self::$country = $v;
            }
        }
        return self::$country = self::apiCountry();
    }

    /**
     * 451 a países fuera de operación. $onBlock opcional: callback para
     * registrar el intento (p. ej. SiteStats::record('geo_block', $cc)).
     * Fail-open: país no resuelto → se permite el acceso.
     */
    public static function gate(?array $allowed = null, ?callable $onBlock = null): void
    {
        if (PHP_SAPI === 'cli') {
            return;
        }
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        if (preg_match('/bot|crawler|spider|slurp|facebookexternal|whatsapp|telegram|linkedin|twitter|discord|pingdom|uptimerobot|lighthouse/i', $ua)) {
            return;
        }
        $path = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
        if (preg_match('#/(api|webhook|webhooks|assets?|static|img|images|css|js|fonts|vendor|uploads?|media)/#i', $path)
            || preg_match('/\.(js|css|map|png|jpe?g|webp|svg|gif|ico|woff2?|ttf|txt|xml|json|webmanifest|pdf|mp4)$/i', $path)
            || preg_match('#/(check|stats-check|stats-beacon|counter|track|mp_webhook|setup|install|unsubscribe)\.php$#i', $path)
            || str_ends_with($path, '/robots.txt') || str_ends_with($path, '/sitemap.xml')) {
            return;
        }
        if ($allowed === null) {
            $list = (string) ($_ENV['GEO_ALLOWED'] ?? getenv('GEO_ALLOWED') ?: 'MX');
            $allowed = array_filter(array_map(
                static fn ($c) => strtoupper(trim($c)),
                explode(',', $list)
            ));
        }
        $cc = self::country();
        if ($cc === null || in_array($cc, $allowed, true)) {
            return;
        }
        if ($onBlock !== null) {
            try { $onBlock($cc); } catch (\Throwable) { /* el tracking nunca rompe la respuesta */ }
        }
        http_response_code(451);
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store');
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="es"><head><meta charset="utf-8">',
             '<meta name="viewport" content="width=device-width,initial-scale=1">',
             '<meta name="robots" content="noindex,nofollow">',
             '<title>Servicio no disponible en tu región</title>',
             '<style>body{font-family:system-ui,sans-serif;background:#f4f5f7;display:flex;min-height:100vh;',
             'align-items:center;justify-content:center;margin:0}',
             '.box{background:#fff;border:1px solid #e2e5ea;border-radius:12px;padding:32px;max-width:420px;text-align:center}',
             'h1{font-size:20px;margin:0 0 8px;color:#1c1e21}p{color:#65676b;font-size:14px;line-height:1.5}</style></head>',
             '<body><div class="box"><h1>Servicio no disponible en tu región</h1>',
             '<p>Por el momento este sitio solo opera en México. ',
             'Si crees que es un error, intenta de nuevo más tarde.</p></div></body></html>';
        exit;
    }

    private static function apiCountry(): ?string
    {
        $flag = strtolower((string) ($_ENV['GEO_LOOKUP'] ?? getenv('GEO_LOOKUP') ?: '1'));
        if (in_array($flag, ['0', 'false', 'no', 'off'], true)) {
            return null;
        }
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null; // IP privada/reservada (CLI local, proxy interno)
        }
        $key = self::prefixKey($ip);
        $tag = preg_replace('/[^a-z0-9]/i', '', (string) ($_ENV['SITE_STATS_SITE'] ?? 'site'));
        $cacheFile = sys_get_temp_dir() . '/vcn_geo_' . $tag . '.json';
        $cache = is_file($cacheFile)
            ? (json_decode((string) @file_get_contents($cacheFile), true) ?: [])
            : [];
        if (isset($cache[$key]) && (int) ($cache[$key]['t'] ?? 0) > time() - 7 * 86400) {
            return $cache[$key]['c'];
        }
        $cc = null;
        $ch = curl_init('https://ipwho.is/' . rawurlencode($ip));
        curl_setopt_array($ch, [
            CURLOPT_CONNECTTIMEOUT => 1,
            CURLOPT_TIMEOUT => 1.5,
            CURLOPT_RETURNTRANSFER => true,
        ]);
        $raw = curl_exec($ch);
        if (is_string($raw) && $raw !== '') {
            $j = json_decode($raw, true);
            $cand = strtoupper((string) ($j['country_code'] ?? ''));
            $cc = preg_match('/^[A-Z]{2}$/', $cand) ? $cand : null;
        }
        $cache[$key] = ['t' => time(), 'c' => $cc];
        if (count($cache) > 2000) {
            $cache = array_slice($cache, -1500, null, true);
        }
        @file_put_contents($cacheFile, json_encode($cache), LOCK_EX);
        return $cc;
    }

    /** Clave de cache: /24 en IPv4, /64 en IPv6 — agrupa sin guardar IPs. */
    private static function prefixKey(string $ip): string
    {
        $sep = str_contains($ip, ':') ? ':' : '.';
        $parts = explode($sep, $ip);
        return implode($sep, array_slice($parts, 0, $sep === ':' ? 4 : 3));
    }
}

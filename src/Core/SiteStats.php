<?php
// EPIC 29 / Site Stats — push de eventos al core (CommercePlatform).
// Encola eventos y los envía al apagar la request (después de responder vía
// *_finish_request cuando existe). Timeout 1.5 s; cualquier fallo se
// descarta en silencio — el tracking nunca rompe la página.
// Vars .env: FF_SITE_STATS_PUSH, SITE_STATS_URL, SITE_STATS_SITE,
// SITE_STATS_KEY, IP_HASH_SALT.

namespace Biblia\Core;

final class SiteStats
{
    private static array $queue = [];
    private static bool $registered = false;
    private static ?bool $enabled = null;

    public static function record(string $event, ?string $entityKey = null, ?string $ref = null): void
    {
        if (!self::enabled()) {
            return;
        }
        $salt = (string) env('IP_HASH_SALT', 'bibliafacil');
        self::$queue[] = [
            'event' => $event,
            'entity_key' => $entityKey,
            'ref' => $ref !== null ? substr($ref, 0, 40) : null,
            'device' => self::device($_SERVER['HTTP_USER_AGENT'] ?? ''),
            'ip_hash' => hash('sha256', $salt . ($_SERVER['REMOTE_ADDR'] ?? 'cli')),
            'cc' => Geo::country(),
            'event_at' => gmdate('Y-m-d H:i:s'),
        ];
        if (!self::$registered) {
            self::$registered = true;
            register_shutdown_function([self::class, 'flush']);
        }
    }

    public static function enabled(): bool
    {
        if (self::$enabled === null) {
            $flag = in_array(strtolower((string) env('FF_SITE_STATS_PUSH', '')), ['1', 'true', 'yes', 'on'], true);
            self::$enabled = $flag
                && (string) env('SITE_STATS_URL', '') !== ''
                && (string) env('SITE_STATS_SITE', '') !== ''
                && (string) env('SITE_STATS_KEY', '') !== '';
        }
        return self::$enabled;
    }

    public static function device(string $ua): string
    {
        if (Metrics::isKnownCrawler($ua)) {
            return 'bot';
        }
        if (preg_match('/mobile|android|iphone|ipod/i', $ua)) {
            return 'mobile';
        }
        return 'desktop';
    }

    public static function flush(): void
    {
        if (self::$queue === []) {
            return;
        }
        try {
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            } elseif (function_exists('litespeed_finish_request')) {
                litespeed_finish_request();
            }
            $body = json_encode([
                'site' => env('SITE_STATS_SITE', ''),
                'events' => self::$queue,
            ], JSON_UNESCAPED_SLASHES);
            $ts = time();
            $sig = hash_hmac('sha256', $ts . '.' . $body, (string) env('SITE_STATS_KEY', ''));
            $ch = curl_init((string) env('SITE_STATS_URL', ''));
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'X-Site-Ts: ' . $ts,
                    'X-Site-Sig: ' . $sig,
                ],
                CURLOPT_CONNECTTIMEOUT => 1,
                CURLOPT_TIMEOUT => 1.5,
                CURLOPT_RETURNTRANSFER => true,
            ]);
            curl_exec($ch);
            curl_close($ch);
            self::$queue = [];
        } catch (\Throwable) {
            self::$queue = [];
        }
    }
}

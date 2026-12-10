<?php

function env(string $key, mixed $default = null): mixed
{
    $value = $_ENV[$key] ?? getenv($key);
    return ($value === false || $value === null || $value === '') ? $default : $value;
}

function config(string $key, mixed $default = null): mixed
{
    static $configs = [];
    [$file, $path] = explode('.', $key, 2) + [1 => null];
    if (!isset($configs[$file])) {
        $filePath = CONFIG_PATH . '/' . $file . '.php';
        $configs[$file] = is_file($filePath) ? require $filePath : [];
    }
    if ($path === null) {
        return $configs[$file];
    }
    $value = $configs[$file];
    foreach (explode('.', $path) as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return $default;
        }
        $value = $value[$segment];
    }
    return $value;
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Traducción: la clave ES el texto en español; lang/{lang}.php lo mapea. */
function t(string $es): string
{
    return \Biblia\Core\I18n::t($es);
}

/** Idioma activo: 'es' | 'en'. */
function lang(): string
{
    return \Biblia\Core\I18n::lang();
}

function url(string $path = ''): string
{
    $path = '/' . ltrim($path, '/');
    $script = dirname($_SERVER['SCRIPT_NAME'] ?? '/');
    return ($script === '/' ? '' : $script) . $path;
}

function asset(string $path): string
{
    $path = ltrim($path, '/');
    $file = BASE_PATH . '/public/assets/' . $path;
    // Fingerprint por contenido (US-210): la URL cambia al editar el asset
    // → el navegador puede cachearlo largo sin riesgo de servir uno viejo.
    $v = is_file($file) ? '?v=' . substr(md5_file($file), 0, 8) : '';
    return url('assets/' . $path) . $v;
}

/**
 * Imagen OpenMoji (CC BY-SA) desde public/assets/omoji/{code}.svg.
 * Devuelve <img> fingerprinted por asset(); decorativa (alt vacío).
 */
function omoji(string $code, string $class = '', string $loading = 'lazy'): string
{
    $file = preg_replace('/[^0-9A-Fa-f-]/', '', $code);
    if ($file === '' || !is_file(BASE_PATH . '/public/assets/omoji/' . strtoupper($file) . '.svg')) {
        return '';
    }
    return '<img class="omoji' . ($class !== '' ? ' ' . e($class) : '') . '" src="'
        . e(asset('omoji/' . strtoupper($file) . '.svg')) . '" alt="" loading="' . $loading . '" decoding="async">';
}

/**
 * Ilustración descargada en public/assets/bibleimg/{slug}.jpg
 * (Sweet Media / FreeBibleImages, CC BY-SA 3.0) o public/assets/arkset/{slug}.png.
 * Devuelve '' si el archivo no existe.
 */
function bimg(string $file, string $class = '', string $dir = 'bibleimg'): string
{
    $file = preg_replace('/[^0-9A-Za-z_-]/', '', $file);
    if ($file === '') {
        return '';
    }
    $ext = $dir === 'arkset' ? 'png' : 'jpg';
    if (!is_file(BASE_PATH . "/public/assets/{$dir}/{$file}.{$ext}")) {
        return '';
    }
    return '<img class="bimg' . ($class !== '' ? ' ' . e($class) : '') . '" src="'
        . e(asset("{$dir}/{$file}.{$ext}")) . '" alt="" loading="lazy" decoding="async">';
}

function view(string $name, array $data = []): void
{
    $viewFile = BASE_PATH . '/app/Views/' . $name . '.php';
    if (!is_file($viewFile)) {
        throw new RuntimeException("Vista no encontrada: {$name}");
    }
    extract($data, EXTR_SKIP);
    ob_start();
    try {
        require $viewFile;
        $content = ob_get_clean();
    } catch (Throwable $exception) {
        ob_end_clean();
        throw $exception;
    }
    $snapshot = isset($_COOKIE['bf_visit_count']) ? (string) $_COOKIE['bf_visit_count'] : null;
    $visits = \Biblia\Core\Stats::visit($snapshot); // [hoy, total] o null si falta la tabla
    if ($visits && (!$snapshot || !preg_match('/^[1-9][0-9]{0,9}$/D', $snapshot))) {
        setcookie('bf_visit_count', (string) $visits[1], [
            'expires' => time() + 1800,
            'path' => '/',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    // EPIC 16 — métricas agregadas (anónimas, tolerantes a fallos)
    $userAgent = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    $crawler = \Biblia\Core\Metrics::isKnownCrawler($userAgent);
    \Biblia\Core\Metrics::session();
    \Biblia\Core\Metrics::bump('pv', $name);
    \Biblia\Core\Metrics::bump($crawler ? 'pv_crawler' : 'pv_other', $name);

    // EPIC 29 — Site Stats: push en paralelo a las métricas locales.
    \Biblia\Core\SiteStats::record('view_page', $name, 'web');
    if (!empty($data['version']['code'])) {
        \Biblia\Core\Metrics::bump('ver', $data['version']['code']);
    }
    if ($name === 'reader' && !empty($data['book']['slug'])) {
        \Biblia\Core\Metrics::bump('cap', $data['version']['code'] . ':' . $data['book']['slug'] . ':' . ($data['chapter'] ?? 0));
        \Biblia\Core\SiteStats::record('view_entity', 'cap/' . $data['version']['code'] . ':' . $data['book']['slug'] . ':' . ($data['chapter'] ?? 0), 'web');
    }
    if ($name === 'search' && ($data['q'] ?? '') !== '' && !$crawler) {
        \Biblia\Core\Metrics::bump('search_submit', $data['version']['code'] ?? '');
    }
    if ($name === 'plan' && !empty($data['slug']) && !$crawler) {
        \Biblia\Core\Metrics::bump('plan_open', $data['slug']);
        \Biblia\Core\SiteStats::record('view_entity', 'plan/' . $data['slug'], 'web');
    }
    if ($name === 'juego' && !empty($data['slug'])) {
        \Biblia\Core\Metrics::bump('game', $data['slug']);
        \Biblia\Core\SiteStats::record('view_entity', 'game/' . $data['slug'], 'web');
    }

    $meta = \Biblia\Core\Seo::build($name, $data); // EPIC 18 — meta dinámico por vista
    ob_start();
    try {
        require BASE_PATH . '/app/Views/layout.php';
        echo ob_get_clean();
    } catch (Throwable $exception) {
        ob_end_clean();
        throw $exception;
    }
}

/**
 * HTML del cuerpo de un versículo: palabras de Jesús en <em class="wj">
 * y capitular opcional (versículo 1). Si el rango wj cubre el primer
 * carácter, se omite la capitular para no partir el span.
 */
function verseHtml(string $text, ?string $wjJson, bool $dropcap = false): string
{
    $ranges = $wjJson ? json_decode($wjJson, true) : null;
    $coversStart = is_array($ranges) && isset($ranges[0]) && (int) $ranges[0][0] === 0;
    if (!$dropcap || $coversStart) {
        return \Biblia\Bible\VerseText::render($text, $wjJson);
    }
    if (is_array($ranges)) {
        $wjJson = json_encode(array_map(fn ($r) => [$r[0] - 1, $r[1]], $ranges));
    }
    return '<span class="dropcap">' . e(mb_substr($text, 0, 1)) . '</span>'
        . \Biblia\Bible\VerseText::render(mb_substr($text, 1), $wjJson);
}

/** Barra de compartir (US-202): links server-side, sin JS obligatorio. */
function sharebar(string $absUrl, string $text, string $source = 'other'): string
{
    $source = in_array($source, ['reader', 'verse', 'votd', 'topic', 'other'], true) ? $source : 'other';
    $u = rawurlencode($absUrl);
    $t = rawurlencode($text);
    // Íconos de marca: Simple Icons (CC0) vía cdn.simpleicons.org — blancos
    // sobre los círculos de color; copiar: Lucide link-2 (ISC).
    $icoWa = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg>';
    $icoTg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><path d="M11.944 0A12 12 0 0 0 0 12a12 12 0 0 0 12 12 12 12 0 0 0 12-12A12 12 0 0 0 12 0a12 12 0 0 0-.056 0zm4.962 7.224c.1-.002.321.023.465.14a.506.506 0 0 1 .171.325c.016.093.036.306.02.472-.18 1.898-.962 6.502-1.36 8.627-.168.9-.499 1.201-.82 1.23-.696.065-1.225-.46-1.9-.902-1.056-.693-1.653-1.124-2.678-1.8-1.185-.78-.417-1.21.258-1.91.177-.184 3.247-2.977 3.307-3.23.007-.032.014-.15-.056-.212s-.174-.041-.249-.024c-.106.024-1.793 1.14-5.061 3.345-.48.33-.913.49-1.302.48-.428-.008-1.252-.241-1.865-.44-.752-.245-1.349-.374-1.297-.789.027-.216.325-.437.893-.663 3.498-1.524 5.83-2.529 6.998-3.014 3.332-1.386 4.025-1.627 4.476-1.635z"/></svg>';
    $icoX = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><path d="M14.234 10.162 22.977 0h-2.072l-7.591 8.824L7.251 0H.258l9.168 13.343L.258 24H2.33l8.016-9.318L16.749 24h6.993zm-2.837 3.299-.929-1.329L3.076 1.56h3.182l5.965 8.532.929 1.329 7.754 11.09h-3.182z"/></svg>';
    $icoFb = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><path d="M9.101 23.691v-7.98H6.627v-3.667h2.474v-1.58c0-4.085 1.848-5.978 5.858-5.978.401 0 .955.042 1.468.103a8.68 8.68 0 0 1 1.141.195v3.325a8.623 8.623 0 0 0-.653-.036 26.805 26.805 0 0 0-.733-.009c-.707 0-1.259.096-1.675.309a1.686 1.686 0 0 0-.679.622c-.258.42-.374.995-.374 1.752v1.297h3.919l-.386 2.103-.287 1.564h-3.246v8.245C19.396 23.238 24 18.179 24 12.044c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.628 3.874 10.35 9.101 11.647Z"/></svg>';
    $icoCp = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 17H7A5 5 0 0 1 7 7h2"/><path d="M15 7h2a5 5 0 1 1 0 10h-2"/><line x1="8" x2="16" y1="12" y2="12"/></svg>';
    $btns = [
        ['wa', 'WhatsApp', $icoWa, "https://wa.me/?text={$t}%20{$u}"],
        ['tg', 'Telegram', $icoTg, "https://t.me/share/url?url={$u}&text={$t}"],
        ['x', 'X', $icoX, "https://twitter.com/intent/tweet?text={$t}&url={$u}"],
        ['fb', 'Facebook', $icoFb, "https://www.facebook.com/sharer/sharer.php?u={$u}"],
    ];
    $h = '<div class="sharebar" data-share-source="' . e($source) . '">';
    foreach ($btns as [$cls, $name, $ico, $href]) {
        $h .= '<a class="share-btn share-' . $cls . '" data-share-channel="' . e($cls) . '" href="' . e($href) . '" target="_blank" rel="noopener" title="Compartir en ' . $name . '" aria-label="' . $name . '">' . $ico . '</a>';
    }
    $h .= '<button type="button" class="share-btn share-cp" data-share-channel="copy" data-copy="' . e($absUrl) . '" title="Copiar enlace" aria-label="Copiar enlace">' . $icoCp . '</button>';
    return $h . '</div>';
}

/** Código de versión preferida: bf_ver (elegida en el switcher) →
 *  bf_pos (última versión leída) → default_version de config. */
function preferredVersionCode(): string
{
    $v = (string) ($_COOKIE['bf_ver'] ?? '');
    if ($v !== '') {
        return $v;
    }
    if (preg_match('#^([a-z0-9-]+)/#', (string) ($_COOKIE['bf_pos'] ?? ''), $m)) {
        return $m[1];
    }
    return (string) config('app.default_version', 'rvr1909');
}

/** Quita acentos para comparaciones (búsqueda, parser). */
function unaccent(string $value): string
{
    return strtr(mb_strtolower($value, 'UTF-8'), [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
        'ü' => 'u', 'ñ' => 'n', 'à' => 'a', 'è' => 'e', 'ì' => 'i',
        'ò' => 'o', 'ù' => 'u',
    ]);
}

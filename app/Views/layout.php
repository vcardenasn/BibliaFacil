<!DOCTYPE html>
<html lang="<?= e($meta['htmlLang'] ?? lang()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? 'Palabra Fiel') ?> · Palabra Fiel</title>
<meta name="description" content="<?= e($meta['desc'] ?? t('Lee la Biblia en múltiples versiones, fácil y rápido.')) ?>">
<?php if (!empty($meta['noindex'])): ?>
<meta name="robots" content="noindex,follow">
<?php endif; ?>
<link rel="canonical" href="<?= e($meta['canonical'] ?? '') ?>">
<meta property="og:type" content="<?= e($meta['ogType'] ?? 'website') ?>">
<meta property="og:title" content="<?= e(($title ?? 'Palabra Fiel') . ' · Palabra Fiel') ?>">
<meta property="og:description" content="<?= e($meta['desc'] ?? '') ?>">
<meta property="og:url" content="<?= e($meta['canonical'] ?? '') ?>">
<meta property="og:site_name" content="Palabra Fiel">
<meta property="og:locale" content="<?= e($meta['locale'] ?? (lang() === 'en' ? 'en_US' : 'es_LA')) ?>">
<?php if (!empty($meta['image'])): ?>
<meta property="og:image" content="<?= e($meta['image']) ?>">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:image" content="<?= e($meta['image']) ?>">
<?php else: ?>
<meta name="twitter:card" content="summary">
<?php endif; ?>
<meta name="twitter:title" content="<?= e(($title ?? 'Palabra Fiel') . ' · Palabra Fiel') ?>">
<meta name="twitter:description" content="<?= e($meta['desc'] ?? '') ?>">
<?php foreach (($meta['hreflang'] ?? []) as $lang => $u): ?>
<link rel="alternate" hreflang="<?= e($lang) ?>" href="<?= e($u) ?>">
<?php endforeach; ?>
<meta name="theme-color" content="#2e4a8a">
<?php if (\Biblia\Core\FeatureFlags::enabled('FF_PWA')): ?>
<link rel="manifest" href="<?= e(url('manifest.webmanifest')) ?>">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="Palabra Fiel">
<?php endif; ?>
<link rel="apple-touch-icon" href="<?= e(asset('icons/apple-touch-icon.png')) ?>">
<link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
<?php foreach (($extraCss ?? []) as $c): ?>
<link rel="stylesheet" href="<?= e(asset($c)) ?>">
<?php endforeach; ?>
<link rel="icon" type="image/svg+xml" href="<?= e(asset('logo.svg')) ?>">
<?php foreach (($meta['jsonld'] ?? []) as $block): ?>
<script type="application/ld+json"><?= json_encode($block, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?></script>
<?php endforeach; ?>
</head>
<body data-view="<?= e($name) ?>" data-crawler="<?= $crawler ? '1' : '0' ?>"<?= !empty($bodyClass) ? ' class="' . e($bodyClass) . '"' : '' ?><?= \Biblia\Core\FeatureFlags::enabled('FF_PWA') ? ' data-sw="' . e(url('sw.js')) . '"' : '' ?>>
<a class="skip-link" href="#main-content"><?= e(t('Saltar al contenido')) ?></a>
<header class="topbar">
    <a class="brand" href="<?= e(url('/')) ?>"><span class="cross" aria-hidden="true">✝</span> Palabra Fiel</a>
    <?php
    $activeSection = explode('/', trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/'))[0];
    $defaultRead = (string) config('app.default_version', 'rvr1909');
    $readCode = in_array($defaultRead, array_column($versions ?? [], 'code'), true) ? $defaultRead : ($versions[0]['code'] ?? 'rvr1909');
    ?>
    <nav class="primary-nav" aria-label="<?= e(t('Navegación principal')) ?>">
        <a href="<?= e(url('/')) ?>"<?= $activeSection === '' ? ' aria-current="page"' : '' ?>><span aria-hidden="true">⌂</span><span><?= e(t('Inicio')) ?></span></a>
        <a href="<?= e(url($readCode)) ?>"<?= in_array($activeSection, array_column($versions ?? [], 'code'), true) ? ' aria-current="true"' : '' ?>><span aria-hidden="true">▤</span><span><?= e(t('Leer')) ?></span></a>
        <a href="<?= e(url('planes')) ?>"<?= $activeSection === 'planes' ? ' aria-current="page"' : '' ?>><span aria-hidden="true">▦</span><span><?= e(t('Planes')) ?></span></a>
        <a href="<?= e(url('temas')) ?>"<?= in_array($activeSection, ['temas', 'guias', 'versiculo', 'versiculo-del-dia', 'v'], true) ? ' aria-current="true"' : '' ?>><span aria-hidden="true">◇</span><span><?= e(t('Explorar')) ?></span></a>
        <a href="<?= e(url('juegos')) ?>"<?= $activeSection === 'juegos' ? ' aria-current="true"' : '' ?>><span aria-hidden="true">✦</span><span><?= e(t('Juegos')) ?></span></a>
        <a href="<?= e(url('mias')) ?>"<?= $activeSection === 'mias' ? ' aria-current="page"' : '' ?>><span aria-hidden="true">♡</span><span><?= e(t('Mis notas')) ?></span></a>
    </nav>
    <?php if (!empty($versions) && !empty($version)): ?>
    <select class="vswitch" id="versionSwitch" data-version="<?= e($version['code']) ?>" aria-label="<?= e(t('Cambiar versión')) ?>" title="<?= e(t('Cambiar versión')) ?>">
        <?php foreach ($versions as $v): ?>
        <option value="<?= e($v['code']) ?>"<?= $v['id'] === $version['id'] ? ' selected' : '' ?>><?= e($v['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <?php endif; ?>
    <form class="goto" method="get" action="<?= e(url('ir')) ?>" role="search">
        <?php if (!empty($version)): ?>
        <input type="hidden" name="v" value="<?= e($version['code']) ?>">
        <?php endif; ?>
        <label class="sr-only" for="quick-reference"><?= e(t('Busca una palabra o referencia bíblica')) ?></label>
        <input id="quick-reference" type="text" name="q" placeholder="<?= e(t('Ej.: amor o Juan 3:16')) ?>" autocomplete="off">
    </form>
    <div class="topnav">
        <span class="langswitch" role="group" aria-label="<?= e(t('Idioma')) ?>">
            <?php if (lang() === 'es'): ?>
            <a class="langsw" href="<?= e(\Biblia\Core\I18n::switchUrl('en')) ?>" hreflang="en" title="Switch to English" aria-label="Switch to English">EN</a>
            <?php else: ?>
            <a class="langsw" href="<?= e(\Biblia\Core\I18n::switchUrl('es')) ?>" hreflang="es" title="Cambiar a español" aria-label="Cambiar a español">ES</a>
            <?php endif; ?>
        </span>
        <?php if (!empty($versions)): ?>
        <a class="navlink" href="<?= e(url('buscar')) ?>" title="<?= e(t('Buscar en la Biblia')) ?>" aria-label="<?= e(t('Buscar en la Biblia')) ?>">⌕</a>
        <?php endif; ?>
        <button type="button" id="themeBtn" title="<?= e(t('Modo oscuro')) ?>" aria-label="<?= e(t('Modo oscuro')) ?>">☾</button>
        <button type="button" id="prefBtn" title="<?= e(t('Apariencia')) ?>" aria-label="<?= e(t('Apariencia')) ?>">⚙</button>
    </div>
</header>

<main class="page" id="main-content">
<?php if (!empty($meta['crumbs'])): ?>
<nav class="crumbs" aria-label="Breadcrumb"><?php
    $last = count($meta['crumbs']) - 1;
    foreach ($meta['crumbs'] as $i => $c): ?>
        <?php if ($i): ?><span class="crumb-sep" aria-hidden="true">›</span><?php endif; ?>
        <?php if ($c['url'] && $i < $last): ?><a class="crumb" href="<?= e($c['url']) ?>"><?= e($c['label']) ?></a>
        <?php else: ?><span class="crumb<?= $i === $last ? ' cur' : '' ?>" aria-current="<?= $i === $last ? 'page' : 'false' ?>"><?= e($c['label']) ?></span><?php endif; ?>
    <?php endforeach; ?>
</nav>
<?php endif; ?>
<?= $content ?>
</main>

<footer class="footer">
    <?php if (!empty($version)): ?>
    <p><?= e($version['name']) ?><?= !empty($version['copyright']) ? ' · ' . e($version['copyright']) : '' ?>
        <?php if (!empty($version['api_bible_id'])): ?>· <?= e(t('provista por')) ?> <a href="https://api.bible" rel="noopener">API.Bible</a><?php endif; ?></p>
    <?php endif; ?>
    <p><?= e(t('Palabra Fiel — lee la Biblia, fácil.')) ?> ·
        <a href="<?= e(url('temas')) ?>"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 5 6.3 6.3a2.4 2.4 0 0 1 0 3.4L17 19"/><path d="M9.586 5.586A2 2 0 0 0 8.172 5H3a1 1 0 0 0-1 1v5.172a2 2 0 0 0 .586 1.414L8.29 18.29a2.426 2.426 0 0 0 3.42 0l3.58-3.58a2.426 2.426 0 0 0 0-3.42z"/><circle cx="6.5" cy="9.5" r=".5" fill="currentColor"/></svg><?= e(t('Temas')) ?></a> ·
        <a href="<?= e(url('planes')) ?>"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 2v4"/><path d="M16 2v4"/><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M3 10h18"/><path d="m9 16 2 2 4-4"/></svg><?= e(t('Planes de lectura')) ?></a> ·
        <a href="<?= e(url('versiculo-del-dia')) ?>"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/></svg><?= e(t('Versículo del día')) ?></a> ·
        <a href="<?= e(url('guias')) ?>"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 7v14"/><path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z"/></svg><?= e(t('Guías')) ?></a> ·
        <a href="<?= e(url('juegos')) ?>"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="6" x2="10" y1="11" y2="11"/><line x1="8" x2="8" y1="9" y2="13"/><line x1="15" x2="15.01" y1="12" y2="12"/><line x1="18" x2="18.01" y1="10" y2="10"/><path d="M17.32 5H6.68a4 4 0 0 0-3.978 3.59c-.006.052-.01.101-.017.152C2.604 9.416 2 14.456 2 16a3 3 0 0 0 3 3c1 0 1.5-.5 2-1l1.414-1.414A2 2 0 0 1 9.828 16h4.344a2 2 0 0 1 1.414.586L17 18c.5.5 1 1 2 1a3 3 0 0 0 3-3c0-1.545-.604-6.584-.685-7.258-.007-.05-.011-.1-.017-.151A4 4 0 0 0 17.32 5z"/></svg><?= e(t('Juegos')) ?></a> ·
        <a href="<?= e(url('licencias')) ?>"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m16 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"/><path d="m2 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"/><path d="M7 21h10"/><path d="M12 3v18"/><path d="M3 7h2c2 0 5-1 7-2 2 1 5 2 7 2h2"/></svg><?= e(t('Licencias')) ?></a> ·
        <a href="/privacidad.php"><?= e(t('Aviso de privacidad')) ?></a></p>
    <?php if (!empty($visits) && env('FF_COUNTER', '1') === '1'): ?>
    <p class="visits"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 9a2 2 0 0 0-2 2v2a2 2 0 0 0 2 2h4a1 1 0 0 1 1 1v4a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2v-4a1 1 0 0 1 1-1h4a2 2 0 0 0 2-2v-2a2 2 0 0 0-2-2h-4a1 1 0 0 1-1-1V4a2 2 0 0 0-2-2h-2a2 2 0 0 0-2 2v4a1 1 0 0 1-1 1z"/></svg><strong><?= number_format($visits[1]) ?></strong> <?= e(t('visitas')) ?></p>
    <?php endif; ?>
    <p><a href="https://omni-hosting.com/?ref=bibliafacil" target="_blank" rel="noopener noreferrer" style="display:inline-flex;align-items:center;gap:.4em;padding:.32em .9em;background:var(--brand,#2e4a8a);color:#fff;border-radius:999px;font-weight:700;text-decoration:none;white-space:nowrap"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="margin-right:0"><circle cx="12" cy="12" r="1"/><path d="M20.2 20.2c2.04-2.03.02-7.36-4.5-11.9-4.54-4.52-9.87-6.54-11.9-4.5-2.04 2.03-.02 7.36 4.5 11.9 4.54 4.52 9.87 6.54 11.9 4.5Z"/><path d="M15.7 15.7c4.52-4.54 6.54-9.87 4.5-11.9-2.03-2.04-7.36-.02-11.9 4.5-4.52 4.54-6.54 9.87-4.5 11.9 2.03 2.04 7.36.02 11.9-4.5Z"/></svg>Una micro experiencia de Átomo</a></p>
</footer>

<script>window.BF_T = <?= json_encode(\Biblia\Core\I18n::all(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;window.BF_LANG = <?= json_encode(lang()) ?>;</script>
<script src="<?= e(asset('app.js')) ?>"></script>
<?php foreach (($extraJs ?? []) as $j): ?>
<script src="<?= e(asset($j)) ?>"></script>
<?php endforeach; ?>
<?php if (\Biblia\Core\FeatureFlags::enabled('FF_PWA')): ?>
<script src="<?= e(asset('sw-register.js')) ?>"></script>
<script src="<?= e(asset('site-stats.js')) ?>" defer></script>
<?php endif; ?>
</body>
</html>

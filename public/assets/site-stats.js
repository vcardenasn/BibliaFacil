// EPIC 29 / Site Stats — complemento JS para sitios con tracking
// server-side: el servidor ya registra view_page/search/cta_click;
// este script solo aporta lo que el servidor no puede ver — duración
// real en página (page_leave con entity_key = pathname), Web Vitals
// y sesión/adquisición en meta. Nunca rompe la página.
(function () {
    'use strict';

    var ENDPOINT = '/stats-beacon.php';

    // --- contexto analytics VCN: sesión (30 min) + adquisición first-touch ---
    // sessionStorage = id por pestaña, muere al cerrar — sin cookies ni IP.
    var _ss = (function () {
        function rand16() {
            try {
                var a = new Uint8Array(8);
                crypto.getRandomValues(a);
                return Array.prototype.map.call(a, function (b) {
                    return ('0' + b.toString(16)).slice(-2);
                }).join('');
            } catch (e) {
                return (Date.now().toString(16) + Math.random().toString(16).slice(2, 10)).slice(-16).padStart(16, '0');
            }
        }
        var now = Date.now(), s = null, acq = {};
        try { s = JSON.parse(sessionStorage.getItem('vcn_ss') || 'null'); } catch (e) {}
        if (!s || !/^[a-f0-9]{16}$/.test(s.id || '') || now - s.t > 30 * 60 * 1000) {
            s = { id: rand16(), t: now };
        } else {
            s.t = now;
        }
        try { sessionStorage.setItem('vcn_ss', JSON.stringify(s)); } catch (e) {}
        try {
            acq = JSON.parse(sessionStorage.getItem('vcn_utm') || 'null') || {};
            if (!Object.keys(acq).length) {
                var q = new URLSearchParams(location.search);
                ['utm_source', 'utm_medium', 'utm_campaign'].forEach(function (k) {
                    var v = (q.get(k) || '').slice(0, 80);
                    if (v) acq[k] = v;
                });
                var rd = '';
                try {
                    rd = document.referrer
                        ? new URL(document.referrer).hostname.replace(/^www\./, '').slice(0, 80)
                        : '';
                } catch (e2) {}
                if (rd && rd !== location.hostname) acq.ref_domain = rd;
                sessionStorage.setItem('vcn_utm', JSON.stringify(acq));
            }
        } catch (e) {}
        return { sid: s.id, meta: acq };
    })();

    function send(e, k, mx) {
        try {
            var body = JSON.stringify({ e: e, k: k, s: _ss.sid, m: Object.assign({}, _ss.meta, mx || {}) });
            if (navigator.sendBeacon) {
                navigator.sendBeacon(ENDPOINT, new Blob([body], { type: 'application/json' }));
            } else {
                fetch(ENDPOINT, { method: 'POST', body: body, keepalive: true, credentials: 'omit' }).catch(function () {});
            }
        } catch (err) { /* nunca romper la página */ }
    }

    // Salida de página: duración real + Web Vitals (LCP/CLS) + pathname
    // como entity_key — alimenta sesiones, rebote, duración, páginas de
    // entrada y adquisición en el dashboard.
    var _t0 = Date.now(), _vit = {};
    try {
        if ('PerformanceObserver' in window) {
            new PerformanceObserver(function (l) {
                var e = l.getEntries().slice(-1)[0];
                if (e) _vit.lcp = Math.round(e.startTime) / 1000;
            }).observe({ type: 'largest-contentful-paint', buffered: true });
            var _cls = 0;
            new PerformanceObserver(function (l) {
                l.getEntries().forEach(function (e) {
                    if (!e.hadRecentInput) _cls += e.value;
                });
                _vit.cls = Math.round(_cls * 1000) / 1000;
            }).observe({ type: 'layout-shift', buffered: true });
        }
    } catch (e) {}
    var _left = false;
    function _leave() {
        if (_left) return;
        _left = true;
        send('page_leave', location.pathname.slice(0, 120),
            Object.assign({ sec: Math.round((Date.now() - _t0) / 1000) }, _vit));
    }
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') _leave();
    });
    window.addEventListener('pagehide', _leave);
})();

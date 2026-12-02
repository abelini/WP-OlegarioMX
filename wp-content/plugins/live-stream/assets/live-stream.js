/**
 * Live Stream — loader y reproductor HLS.
 *
 * El script se carga siempre (es pequeño), pero la hoja de estilos y hls.js
 * solo se descargan cuando el endpoint confirma que hay una transmisión activa.
 */
(function () {
    'use strict';

    var config = window.LiveStreamConfig;

    if (!config || !config.endpoint) {
        return;
    }

    if (window.__liveStreamBooted) {
        return;
    }

    window.__liveStreamBooted = true;

    var ASSETS = config.assets || '';
    var VERSION = config.version || '1';
    var STRINGS = config.strings || {};
    var POLL_INTERVAL = Math.max(15000, parseInt(config.pollInterval, 10) || 60000);
    var STORAGE_PREFIX = 'live_stream_state:';
    var SVG_CLOSE = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18"/></svg>';
    var SVG_EXPAND = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M9 3H3v6M15 21h6v-6M21 9V3h-6M3 15v6h6"/></svg>';

    var payload = null;
    var root = null;
    var els = null;
    var hls = null;
    var hlsPromise = null;
    var pollTimer = null;
    var endTimer = null;
    var suppressedKey = null;
    var clockOffset = 0;
    var networkTries = 0;

    function str(key, fallback) {
        return STRINGS[key] || fallback;
    }

    function storageGet(key) {
        try {
            return window.localStorage.getItem(key);
        } catch (error) {
            return null;
        }
    }

    function storageSet(key, value) {
        try {
            window.localStorage.setItem(key, value);
        } catch (error) {
            /* localStorage puede estar bloqueado: se ignora. */
        }
    }

    function storageKey(event) {
        return STORAGE_PREFIX + (event && event.eventKey ? event.eventKey : 'default');
    }

    function fetchState() {
        if (!window.fetch) {
            return;
        }

        var separator = config.endpoint.indexOf('?') === -1 ? '?' : '&';
        var url = config.endpoint + separator + '_=' + Date.now();

        window.fetch(url, {
            credentials: 'omit',
            cache: 'no-store',
            headers: { Accept: 'application/json' }
        }).then(function (response) {
            return response && response.ok ? response.json() : null;
        }).then(function (data) {
            if (!data) {
                return;
            }

            if (typeof data.serverNow === 'number') {
                clockOffset = data.serverNow - Date.now();
            }

            if (data.active) {
                handleActive(data);
            } else {
                handleInactive();
            }
        }).catch(function () {
            /* Sin conexión: se reintenta en el siguiente ciclo. */
        });
    }

    function handleActive(data) {
        if (suppressedKey && suppressedKey !== data.eventKey) {
            suppressedKey = null;
        }

        if (suppressedKey && suppressedKey === data.eventKey) {
            return;
        }

        if (!root) {
            mount(data);
            return;
        }

        if (!payload || payload.eventKey !== data.eventKey) {
            teardown();
            mount(data);
            return;
        }

        payload = data;

        if (els) {
            els.title.textContent = data.title || str('default', 'Transmisión en vivo');
            els.ends.textContent = endsLabel();
        }

        scheduleEnd();
    }

    function handleInactive() {
        if (root) {
            teardown();
        }

        payload = null;
    }

    function mount(data) {
        payload = data;
        networkTries = 0;

        loadStyles();
        buildDom();

        var stored = storageGet(storageKey(data));
        var startMini = stored === 'minimized' || stored === 'dismissed';

        setMode(startMini ? 'mini' : 'overlay');
        startPlayer();
        scheduleEnd();
    }

    function loadStyles() {
        if (document.getElementById('live-stream-css')) {
            return;
        }

        var link = document.createElement('link');
        link.id = 'live-stream-css';
        link.rel = 'stylesheet';
        link.href = ASSETS + 'live-stream.css?v=' + encodeURIComponent(VERSION);
        document.head.appendChild(link);
    }

    function buildDom() {
        root = document.createElement('div');
        root.className = 'live-stream';
        root.setAttribute('data-mode', 'overlay');
        root.innerHTML = [
            '<div class="live-stream__backdrop"></div>',
            '<div class="live-stream__dialog" role="dialog" aria-modal="true" tabindex="-1">',
                '<div class="live-stream__head">',
                    '<span class="live-stream__badge"><span class="live-stream__dot"></span><span class="live-stream__badge-text"></span></span>',
                    '<h2 class="live-stream__title"></h2>',
                    '<div class="live-stream__actions">',
                        '<button type="button" class="live-stream__btn live-stream__expand" hidden></button>',
                        '<button type="button" class="live-stream__btn live-stream__close"></button>',
                    '</div>',
                '</div>',
                '<div class="live-stream__stage">',
                    '<video class="live-stream__video" controls playsinline preload="auto"></video>',
                    '<button type="button" class="live-stream__unmute" hidden></button>',
                    '<div class="live-stream__loader">',
                        '<span class="live-stream__spinner"></span>',
                        '<span class="live-stream__loader-text"></span>',
                    '</div>',
                    '<div class="live-stream__error" hidden>',
                        '<span class="live-stream__error-text"></span>',
                        '<button type="button" class="live-stream__retry"></button>',
                    '</div>',
                '</div>',
                '<div class="live-stream__foot"><span class="live-stream__ends"></span></div>',
            '</div>'
        ].join('');

        document.body.appendChild(root);

        els = {
            backdrop: root.querySelector('.live-stream__backdrop'),
            dialog: root.querySelector('.live-stream__dialog'),
            badgeText: root.querySelector('.live-stream__badge-text'),
            title: root.querySelector('.live-stream__title'),
            expand: root.querySelector('.live-stream__expand'),
            close: root.querySelector('.live-stream__close'),
            stage: root.querySelector('.live-stream__stage'),
            video: root.querySelector('.live-stream__video'),
            unmute: root.querySelector('.live-stream__unmute'),
            loader: root.querySelector('.live-stream__loader'),
            loaderText: root.querySelector('.live-stream__loader-text'),
            error: root.querySelector('.live-stream__error'),
            errorText: root.querySelector('.live-stream__error-text'),
            retry: root.querySelector('.live-stream__retry'),
            ends: root.querySelector('.live-stream__ends')
        };

        els.badgeText.textContent = str('live', 'EN VIVO');
        els.title.textContent = payload.title || str('default', 'Transmisión en vivo');
        els.loaderText.textContent = str('loading', 'Cargando transmisión…');
        els.errorText.textContent = str('error', 'No se pudo cargar la transmisión.');
        els.retry.textContent = str('retry', 'Reintentar');
        els.unmute.textContent = str('unmute', 'Activar sonido');
        els.dialog.setAttribute('aria-label', str('dialog', 'Transmisión en vivo'));
        els.expand.setAttribute('aria-label', str('expand', 'Ampliar'));
        els.expand.innerHTML = SVG_EXPAND;
        els.close.innerHTML = SVG_CLOSE;
        els.ends.textContent = endsLabel();

        els.video.addEventListener('playing', function () {
            if (els) {
                els.loader.hidden = true;
            }
        });

        els.video.addEventListener('canplay', function () {
            if (els) {
                els.loader.hidden = true;
            }
        });

        els.video.addEventListener('waiting', function () {
            if (els && els.error.hidden) {
                els.loader.hidden = false;
            }
        });

        els.video.addEventListener('volumechange', function () {
            if (els) {
                els.unmute.hidden = !els.video.muted;
            }
        });

        els.video.addEventListener('error', function () {
            if (!hls) {
                showError();
            }
        });

        els.unmute.addEventListener('click', function () {
            if (!els) {
                return;
            }

            els.video.muted = false;
            els.unmute.hidden = true;

            var promise = els.video.play();

            if (promise && typeof promise.catch === 'function') {
                promise.catch(function () {});
            }
        });

        els.retry.addEventListener('click', function () {
            startPlayer();
        });

        els.close.addEventListener('click', function () {
            if (!root || !payload) {
                return;
            }

            if (root.getAttribute('data-mode') === 'overlay') {
                setMode('mini');
                storageSet(storageKey(payload), 'minimized');
            } else {
                storageSet(storageKey(payload), 'dismissed');
                suppressedKey = payload.eventKey;
                teardown();
            }
        });

        els.expand.addEventListener('click', function () {
            setMode('overlay');
        });

        els.backdrop.addEventListener('click', function () {
            if (root && root.getAttribute('data-mode') === 'overlay' && payload) {
                setMode('mini');
                storageSet(storageKey(payload), 'minimized');
            }
        });

        document.addEventListener('keydown', onKeyDown);
    }

    function onKeyDown(event) {
        if (!root || !payload || event.key !== 'Escape') {
            return;
        }

        if (root.getAttribute('data-mode') === 'overlay') {
            event.preventDefault();
            setMode('mini');
            storageSet(storageKey(payload), 'minimized');
        }
    }

    function setMode(mode) {
        if (!root) {
            return;
        }

        root.setAttribute('data-mode', mode);
        document.body.classList.toggle('live-stream-lock', mode === 'overlay');

        if (els) {
            els.close.setAttribute('aria-label', mode === 'overlay' ? str('minimize', 'Minimizar') : str('close', 'Cerrar'));
            els.expand.hidden = mode !== 'mini';
            els.dialog.setAttribute('aria-modal', mode === 'overlay' ? 'true' : 'false');
        }

        if (mode === 'overlay' && els) {
            window.requestAnimationFrame(function () {
                if (!els) {
                    return;
                }

                try {
                    els.dialog.focus({ preventScroll: true });
                } catch (error) {
                    els.dialog.focus();
                }
            });
        }
    }

    function endsLabel() {
        if (!payload || !payload.endsAt) {
            return '';
        }

        try {
            var locale = document.documentElement.lang || undefined;
            var time = new Date(payload.endsAt).toLocaleTimeString(locale, {
                hour: '2-digit',
                minute: '2-digit'
            });

            return str('endsAt', 'Termina a las %s').replace('%s', time);
        } catch (error) {
            return '';
        }
    }

    function scheduleEnd() {
        if (endTimer) {
            window.clearTimeout(endTimer);
            endTimer = null;
        }

        if (!payload || !payload.endsAt) {
            return;
        }

        var remaining = payload.endsAt - (Date.now() + clockOffset);

        if (remaining <= 0) {
            handleInactive();
            return;
        }

        endTimer = window.setTimeout(handleInactive, Math.min(remaining, 2147483647));
    }

    function startPlayer() {
        if (!els || !payload || !payload.src) {
            showError();
            return;
        }

        destroyHls();
        networkTries = 0;

        els.loader.hidden = false;
        els.error.hidden = true;
        els.unmute.hidden = true;
        els.video.muted = false;
        els.video.setAttribute('playsinline', '');
        els.video.playsInline = true;

        if (els.video.canPlayType('application/vnd.apple.mpegurl')) {
            els.video.src = payload.src;
            attemptPlay();
            return;
        }

        loadHls().then(function (Hls) {
            if (!root || !els) {
                return;
            }

            if (!Hls || !Hls.isSupported()) {
                showError();
                return;
            }

            hls = new Hls({ enableWorker: false });
            hls.on(Hls.Events.ERROR, function (event, data) {
                onHlsError(Hls, data);
            });
            hls.on(Hls.Events.MANIFEST_PARSED, function () {
                networkTries = 0;
                attemptPlay();
            });
            hls.loadSource(payload.src);
            hls.attachMedia(els.video);
        }).catch(function () {
            showError();
        });
    }

    function loadHls() {
        if (window.Hls) {
            return window.Promise.resolve(window.Hls);
        }

        if (hlsPromise) {
            return hlsPromise;
        }

        hlsPromise = new window.Promise(function (resolve, reject) {
            var script = document.createElement('script');
            script.src = ASSETS + 'hls.min.js?v=' + encodeURIComponent(VERSION);
            script.async = true;
            script.onload = function () {
                if (window.Hls) {
                    resolve(window.Hls);
                } else {
                    hlsPromise = null;
                    reject(new Error('hls.js no disponible'));
                }
            };
            script.onerror = function () {
                hlsPromise = null;
                reject(new Error('No se pudo cargar hls.js'));
            };
            document.head.appendChild(script);
        });

        return hlsPromise;
    }

    function onHlsError(Hls, data) {
        if (!data || !data.fatal || !hls) {
            return;
        }

        if (data.type === Hls.ErrorTypes.NETWORK_ERROR && networkTries < 3) {
            networkTries += 1;
            window.setTimeout(function () {
                if (hls) {
                    hls.startLoad();
                }
            }, 2000 * networkTries);
            return;
        }

        if (data.type === Hls.ErrorTypes.MEDIA_ERROR && networkTries < 3) {
            networkTries += 1;
            hls.recoverMediaError();
            return;
        }

        showError();
    }

    function attemptPlay() {
        if (!els) {
            return;
        }

        var promise = els.video.play();

        if (promise && typeof promise.catch === 'function') {
            promise.catch(function () {
                if (!els || !els.video.paused) {
                    return;
                }

                els.video.muted = true;
                els.unmute.hidden = false;

                var retry = els.video.play();

                if (retry && typeof retry.catch === 'function') {
                    retry.catch(function () {});
                }
            });
        }
    }

    function showError() {
        if (!els) {
            return;
        }

        destroyHls();
        els.loader.hidden = true;
        els.unmute.hidden = true;
        els.error.hidden = false;
    }

    function destroyHls() {
        if (hls) {
            try {
                hls.destroy();
            } catch (error) {
                /* se ignora */
            }

            hls = null;
        }
    }

    function teardown() {
        if (endTimer) {
            window.clearTimeout(endTimer);
            endTimer = null;
        }

        destroyHls();

        if (els && els.video) {
            try {
                els.video.pause();
                els.video.removeAttribute('src');
                els.video.load();
            } catch (error) {
                /* se ignora */
            }
        }

        document.removeEventListener('keydown', onKeyDown);

        if (root && root.parentNode) {
            root.parentNode.removeChild(root);
        }

        root = null;
        els = null;
        payload = null;
        networkTries = 0;
        document.body.classList.remove('live-stream-lock');
    }

    function startPolling() {
        fetchState();

        pollTimer = window.setInterval(fetchState, POLL_INTERVAL);

        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'visible') {
                fetchState();
            }
        });

        window.addEventListener('online', fetchState);
    }

    startPolling();
})();

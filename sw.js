/**
 * School Management System — Instant Load Service Worker
 * Caches static assets (CDN + local) and serves background-preloaded HTML pages
 * with zero-latency Stale-While-Revalidate on both desktop and mobile.
 */
const STATIC_CACHE = 'sms-static-v1';
const PAGE_CACHE = 'sms-pages-v1';
const PAGE_TTL_MS = 2 * 60 * 1000; // 2 minutes fresh window

const NEVER_CACHE_PATTERNS = [
    /\/api\//i,
    /\/mobile\//i,
    /login\.php/i,
    /logout\.php/i,
    /parent_logout\.php/i,
    /install\.php/i,
    /maintenance\.php/i,
    /reset_app\.php/i,
    /backup_restore\.php/i,
    /backup_data\.php/i,
    /export_/i,
    /print_/i,
    /generate_/i,
    /download/i,
];

const STATIC_EXTENSIONS = /\.(?:js|css|png|jpe?g|gif|svg|ico|webp|woff2?|ttf|eot)(?:\?.*)?$/i;

function isExcludedPath(urlStr) {
    return NEVER_CACHE_PATTERNS.some((pattern) => pattern.test(urlStr));
}

function isStaticAsset(url) {
    if (url.origin === self.location.origin) {
        if (url.pathname.includes('/mobile/')) return false;
        return STATIC_EXTENSIONS.test(url.pathname) || url.pathname.includes('/assets/');
    }
    // Cache known CDN static assets (Tailwind, FontAwesome, Chart.js, Google Fonts)
    const allowedHosts = [
        'cdn.tailwindcss.com',
        'cdn.jsdelivr.net',
        'cdnjs.cloudflare.com',
        'fonts.googleapis.com',
        'fonts.gstatic.com',
    ];
    return allowedHosts.includes(url.hostname);
}

function stampResponse(response) {
    const headers = new Headers(response.headers);
    headers.set('x-sms-cached-at', String(Date.now()));
    return response.clone().blob().then((body) => new Response(body, {
        status: response.status,
        statusText: response.statusText,
        headers,
    }));
}

function normalizePageUrl(rawUrl) {
    try {
        const u = new URL(rawUrl, self.location.origin);
        u.hash = '';
        return u.toString();
    } catch (_) {
        return rawUrl;
    }
}

async function isCacheableHtmlResponse(response, requestedUrl) {
    if (!response || !response.ok) return false;
    if (response.type !== 'basic' && response.type !== 'default') return false;
    // Never cache redirected login responses
    if (response.redirected && isExcludedPath(response.url)) return false;
    if (isExcludedPath(requestedUrl)) return false;
    const contentType = response.headers.get('content-type') || '';
    return contentType.includes('text/html');
}

async function storePageInCache(url, response) {
    const ok = await isCacheableHtmlResponse(response, url);
    if (!ok) return false;
    const cache = await caches.open(PAGE_CACHE);
    const stamped = await stampResponse(response);
    await cache.put(normalizePageUrl(url), stamped);
    return true;
}

async function fetchAndCachePage(url) {
    const cleanUrl = normalizePageUrl(url);
    if (isExcludedPath(cleanUrl)) return null;
    try {
        const response = await fetch(cleanUrl, {
            credentials: 'same-origin',
            headers: { 'X-SMS-Preload': '1' },
            redirect: 'follow',
        });
        await storePageInCache(cleanUrl, response);
        return response;
    } catch (_) {
        return null;
    }
}

self.addEventListener('install', (event) => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const keys = await caches.keys();
        await Promise.all(
            keys
                .filter((key) => key !== STATIC_CACHE && key !== PAGE_CACHE)
                .map((key) => caches.delete(key))
        );
        await self.clients.claim();
    })());
});

self.addEventListener('message', (event) => {
    const data = event.data;
    if (!data || typeof data !== 'object') return;

    if (data.type === 'INVALIDATE_PAGE_CACHE') {
        event.waitUntil(caches.delete(PAGE_CACHE));
    } else if (data.type === 'INVALIDATE_URL' && data.url) {
        event.waitUntil((async () => {
            const cache = await caches.open(PAGE_CACHE);
            await cache.delete(normalizePageUrl(data.url));
        })());
    } else if (data.type === 'CACHE_PAGE' && data.url) {
        event.waitUntil(fetchAndCachePage(data.url));
    }
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') {
        // Any mutating request invalidates cached HTML pages so fresh data is shown
        if (req.url.startsWith(self.location.origin) && !req.url.includes('/mobile/')) {
            event.waitUntil(caches.delete(PAGE_CACHE));
        }
        return;
    }

    let url;
    try {
        url = new URL(req.url);
    } catch (_) {
        return;
    }

    // Do not touch Flutter mobile app requests
    if (url.pathname.includes('/mobile/')) return;

    // 1. Static Assets: Cache-First with background refresh
    if (isStaticAsset(url)) {
        event.respondWith((async () => {
            const cache = await caches.open(STATIC_CACHE);
            const cached = await cache.match(req);
            if (cached) {
                // Silent background refresh for same-origin assets
                if (url.origin === self.location.origin) {
                    event.waitUntil(
                        fetch(req).then((fresh) => {
                            if (fresh && (fresh.ok || fresh.type === 'opaque')) {
                                return cache.put(req, fresh.clone());
                            }
                        }).catch(() => {})
                    );
                }
                return cached;
            }
            try {
                const fresh = await fetch(req);
                if (fresh && (fresh.ok || fresh.type === 'opaque')) {
                    cache.put(req, fresh.clone()).catch(() => {});
                }
                return fresh;
            } catch (_) {
                return cached || Response.error();
            }
        })());
        return;
    }

    // Only handle same-origin HTML requests from here on
    if (url.origin !== self.location.origin) return;

    // Logout immediately clears cached pages
    if (/logout\.php/i.test(url.pathname)) {
        event.waitUntil(caches.delete(PAGE_CACHE));
        return;
    }

    // Skip excluded endpoints (API, exports, print pages, login, etc.)
    if (isExcludedPath(url.toString())) return;

    // 2. HTML Navigation Requests: Instant from preloaded cache (Stale-While-Revalidate)
    if (req.mode === 'navigate') {
        const cleanUrl = normalizePageUrl(url.toString());
        event.respondWith((async () => {
            const cache = await caches.open(PAGE_CACHE);
            const cached = await cache.match(cleanUrl);

            if (cached) {
                const cachedAt = Number(cached.headers.get('x-sms-cached-at') || 0);
                const age = Date.now() - cachedAt;

                if (age <= PAGE_TTL_MS) {
                    // Fresh enough: return INSTANTLY (0ms) and revalidate silently in background
                    event.waitUntil(fetchAndCachePage(cleanUrl));
                    return cached;
                }

                // Older than TTL: try network quickly, fall back to cached copy if slow/offline
                try {
                    const networkPromise = fetch(req).then(async (res) => {
                        await storePageInCache(cleanUrl, res);
                        return res;
                    });
                    const timeoutPromise = new Promise((resolve) =>
                        setTimeout(() => resolve(null), 1200)
                    );
                    const raceResult = await Promise.race([networkPromise, timeoutPromise]);
                    if (raceResult) return raceResult;
                    // Still keep refreshing cache in background
                    event.waitUntil(networkPromise.catch(() => {}));
                    return cached;
                } catch (_) {
                    return cached;
                }
            }

            // Cache miss: fetch from network and store for next instant open
            try {
                const fresh = await fetch(req);
                event.waitUntil(storePageInCache(cleanUrl, fresh.clone()));
                return fresh;
            } catch (_) {
                return Response.error();
            }
        })());
    }
});

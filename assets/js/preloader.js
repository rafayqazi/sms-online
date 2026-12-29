/**
 * School Management System — Background Page Preloader & Zero-Latency Engine
 *
 * Preloads accessible pages silently in the background right after login / dashboard load,
 * caches them via the Service Worker Cache API (with Stale-While-Revalidate),
 * enables browser Speculation Rules prerendering (Chrome Desktop & Android),
 * and prefetches on hover / mobile touchstart for near-zero page load times.
 */
(function () {
    'use strict';

    if (window.__SMS_PRELOADER_INIT__) return;
    window.__SMS_PRELOADER_INIT__ = true;

    const BASE_PATH = (typeof APP_BASE_PATH !== 'undefined') ? APP_BASE_PATH : '';
    const PAGE_CACHE_NAME = 'sms-pages-v1';
    const PAGE_TTL_MS = 2 * 60 * 1000; // 2 minutes
    const CACHE_KEY_PREFIX = 'sms_preloaded_';

    const EXCLUDED_PATTERNS = [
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

    const state = {
        preloaded: new Set(),
        inFlight: new Set(),
        queue: [],
        activeWorkers: 0,
        swReady: false,
    };

    const connection = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
    const isSaveData = Boolean(connection && connection.saveData);
    const isSlowConnection = Boolean(connection && /(^|[^a-z])(2g|slow-2g)([^a-z]|$)/i.test(connection.effectiveType || ''));
    const isMobile = window.matchMedia && window.matchMedia('(max-width: 767px)').matches;
    const MAX_CONCURRENCY = (isMobile && isSlowConnection) ? 1 : 2;

    function normalizeUrl(rawHref) {
        if (!rawHref) return null;
        if (typeof rawHref !== 'string') return null;
        const trimmed = rawHref.trim();
        if (!trimmed || trimmed.startsWith('#') || trimmed.startsWith('javascript:') || trimmed.startsWith('mailto:') || trimmed.startsWith('tel:')) {
            return null;
        }
        try {
            const url = new URL(trimmed, window.location.href);
            if (url.origin !== window.location.origin) return null;
            url.hash = '';
            return url.toString();
        } catch (_) {
            return null;
        }
    }

    function isExcludedUrl(urlStr) {
        if (!urlStr) return true;
        return EXCLUDED_PATTERNS.some((pattern) => pattern.test(urlStr));
    }

    function isEligibleLink(anchor) {
        if (!anchor || anchor.tagName !== 'A') return null;
        if (anchor.hasAttribute('download') || anchor.hasAttribute('data-no-preload')) return null;
        const target = anchor.getAttribute('target');
        if (target && target !== '_self') return null;
        const url = normalizeUrl(anchor.getAttribute('href'));
        if (!url || isExcludedUrl(url)) return null;
        return url;
    }

    function getCurrentCleanUrl() {
        return normalizeUrl(window.location.href);
    }

    // --- Cache Helpers ---
    async function hasFreshCachedCopy(url) {
        if (!('caches' in window)) return false;
        try {
            const cache = await caches.open(PAGE_CACHE_NAME);
            const match = await cache.match(url);
            if (!match) return false;
            const cachedAt = Number(match.headers.get('x-sms-cached-at') || 0);
            return (Date.now() - cachedAt) < PAGE_TTL_MS;
        } catch (_) {
            return false;
        }
    }

    async function storeResponseInCache(url, response) {
        if (!('caches' in window)) return false;
        if (!response || !response.ok) return false;
        if (response.type !== 'basic' && response.type !== 'default') return false;
        if (response.redirected && isExcludedUrl(response.url)) return false;
        const ct = response.headers.get('content-type') || '';
        if (!ct.includes('text/html')) return false;

        try {
            const headers = new Headers(response.headers);
            headers.set('x-sms-cached-at', String(Date.now()));
            const body = await response.blob();
            const stamped = new Response(body, {
                status: response.status,
                statusText: response.statusText,
                headers,
            });
            const cache = await caches.open(PAGE_CACHE_NAME);
            await cache.put(url, stamped);
            return true;
        } catch (_) {
            return false;
        }
    }

    async function clearPageCache() {
        state.preloaded.clear();
        state.queue.length = 0;
        if ('caches' in window) {
            try {
                await caches.delete(PAGE_CACHE_NAME);
            } catch (_) {}
        }
        if (navigator.serviceWorker && navigator.serviceWorker.controller) {
            navigator.serviceWorker.controller.postMessage({ type: 'INVALIDATE_PAGE_CACHE' });
        }
        try {
            Object.keys(sessionStorage).forEach((k) => {
                if (k.startsWith(CACHE_KEY_PREFIX)) sessionStorage.removeItem(k);
            });
        } catch (_) {}
    }

    async function invalidateUrl(rawUrl) {
        const url = normalizeUrl(rawUrl);
        if (!url) return;
        state.preloaded.delete(url);
        if ('caches' in window) {
            try {
                const cache = await caches.open(PAGE_CACHE_NAME);
                await cache.delete(url);
            } catch (_) {}
        }
        if (navigator.serviceWorker && navigator.serviceWorker.controller) {
            navigator.serviceWorker.controller.postMessage({ type: 'INVALIDATE_URL', url });
        }
    }

    // --- Single URL Preload ---
    async function preloadUrl(rawUrl, options) {
        const opts = options || {};
        const url = normalizeUrl(rawUrl);
        if (!url || isExcludedUrl(url)) return false;
        if (url === getCurrentCleanUrl() && !opts.force) return false;
        if (state.inFlight.has(url)) return false;
        if (!opts.force && state.preloaded.has(url)) return true;

        if (!opts.force) {
            const alreadyFresh = await hasFreshCachedCopy(url);
            if (alreadyFresh) {
                state.preloaded.add(url);
                return true;
            }
        }

        state.inFlight.add(url);
        try {
            const response = await fetch(url, {
                method: 'GET',
                credentials: 'same-origin',
                priority: opts.highPriority ? 'high' : 'low',
                headers: { 'X-SMS-Preload': '1' },
                redirect: 'follow',
            });

            // If session expired (redirected to login), stop preloading
            if (response.redirected && /login\.php/i.test(response.url)) {
                state.queue.length = 0;
                return false;
            }

            const stored = await storeResponseInCache(url, response);
            if (stored) {
                state.preloaded.add(url);
                try {
                    sessionStorage.setItem(CACHE_KEY_PREFIX + url, String(Date.now()));
                } catch (_) {}
            } else {
                // Fallback browser document prefetch for browsers without Cache API
                addPrefetchHint(url);
                state.preloaded.add(url);
            }
            return true;
        } catch (_) {
            return false;
        } finally {
            state.inFlight.delete(url);
        }
    }

    function addPrefetchHint(url) {
        if (document.querySelector(`link[rel="prefetch"][href="${CSS.escape ? CSS.escape(url) : url}"]`)) return;
        const link = document.createElement('link');
        link.rel = 'prefetch';
        link.as = 'document';
        link.href = url;
        document.head.appendChild(link);
    }

    // --- Background Queue Worker ---
    function enqueueUrls(urls) {
        const currentUrl = getCurrentCleanUrl();
        const seen = new Set(state.queue);
        urls.forEach((raw) => {
            const url = normalizeUrl(raw);
            if (!url || isExcludedUrl(url)) return;
            if (url === currentUrl) return;
            if (state.preloaded.has(url) || state.inFlight.has(url) || seen.has(url)) return;
            seen.add(url);
            state.queue.push(url);
        });
        drainQueue();
    }

    function drainQueue() {
        while (state.activeWorkers < MAX_CONCURRENCY && state.queue.length > 0) {
            const nextUrl = state.queue.shift();
            if (!nextUrl || state.preloaded.has(nextUrl) || state.inFlight.has(nextUrl)) continue;
            state.activeWorkers++;
            preloadUrl(nextUrl)
                .catch(() => {})
                .finally(() => {
                    state.activeWorkers--;
                    // Tiny breathing room so UI stays silky smooth on mobile
                    setTimeout(drainQueue, isMobile ? 120 : 60);
                });
        }
    }

    // --- Collect All Accessible Pages in Priority Order ---
    function collectNavUrls() {
        const priority = [];
        const secondary = [];

        // Priority 1: Mobile bottom nav (Dashboard, Students, Attendance, Fees)
        document.querySelectorAll('.mobile-bottom-nav a[href]').forEach((a) => {
            const url = isEligibleLink(a);
            if (url) priority.push(url);
        });

        // Priority 2: Sidebar nav links
        document.querySelectorAll('#sidebar nav a[href]').forEach((a) => {
            const url = isEligibleLink(a);
            if (!url) return;
            if (/(?:students|attendance|fees|index|teacher_dashboard)\.php/i.test(url)) {
                priority.push(url);
            } else {
                secondary.push(url);
            }
        });

        // Priority 3: Feature search shortcuts JSON
        const featureSearchData = document.getElementById('feature-search-data');
        if (featureSearchData && featureSearchData.textContent) {
            try {
                const items = JSON.parse(featureSearchData.textContent);
                if (Array.isArray(items)) {
                    items.forEach((item) => {
                        const url = normalizeUrl(item && item.url);
                        if (url && !isExcludedUrl(url)) secondary.push(url);
                    });
                }
            } catch (_) {}
        }

        // Deduplicate while preserving priority order
        const unique = [];
        const seen = new Set();
        priority.concat(secondary).forEach((url) => {
            if (!seen.has(url)) {
                seen.add(url);
                unique.push(url);
            }
        });

        return { all: unique, priority: Array.from(new Set(priority)) };
    }

    // --- Speculation Rules API (Chrome Desktop + Android / Edge) ---
    function injectSpeculationRules(priorityUrls) {
        if (!HTMLScriptElement.supports || !HTMLScriptElement.supports('speculationrules')) return;
        if (isSaveData || isSlowConnection) return;
        if (document.getElementById('sms-speculation-rules')) return;

        const rules = {
            prefetch: [
                {
                    where: {
                        and: [
                            { href_matches: '/*' },
                            { not: { href_matches: '/*logout*' } },
                            { not: { href_matches: '/*login*' } },
                            { not: { href_matches: '/*api/*' } },
                            { not: { href_matches: '/*mobile/*' } },
                            { not: { href_matches: '/*print_*' } },
                            { not: { href_matches: '/*export_*' } },
                            { not: { href_matches: '/*generate_*' } },
                            { not: { href_matches: '/*backup_*' } },
                            { not: { href_matches: '/*reset_*' } },
                            { not: { selector_matches: '[target="_blank"], [download], [data-no-preload]' } },
                        ],
                    },
                    eagerness: 'moderate',
                },
            ],
        };

        // Prerender top 3 most-visited pages (Students, Attendance, Fees/Dashboard) for literal 0ms switch
        const topUrls = priorityUrls
            .filter((u) => u !== getCurrentCleanUrl() && !isExcludedUrl(u))
            .slice(0, isMobile ? 2 : 3);

        if (topUrls.length > 0) {
            rules.prerender = [
                {
                    urls: topUrls,
                    eagerness: 'eager',
                },
            ];
        }

        const script = document.createElement('script');
        script.id = 'sms-speculation-rules';
        script.type = 'speculationrules';
        script.textContent = JSON.stringify(rules);
        document.head.appendChild(script);
    }

    // --- Top Navigation Progress Bar ---
    let progressBar = null;
    let progressTimer = null;

    function ensureProgressBar() {
        if (progressBar && progressBar.isConnected) return progressBar;
        progressBar = document.createElement('div');
        progressBar.id = 'sms-nav-progress';
        progressBar.setAttribute('aria-hidden', 'true');
        progressBar.style.cssText = [
            'position:fixed',
            'top:0',
            'left:0',
            'height:3px',
            'width:0%',
            'z-index:99999',
            'pointer-events:none',
            'opacity:0',
            'background:linear-gradient(90deg,#10b981,#4f46e5)',
            'box-shadow:0 0 8px rgba(16,185,129,0.55)',
            'transition:width 180ms ease, opacity 180ms ease',
        ].join(';');
        document.body.appendChild(progressBar);
        return progressBar;
    }

    function startProgressBar() {
        const bar = ensureProgressBar();
        clearTimeout(progressTimer);
        bar.style.opacity = '1';
        bar.style.width = '35%';
        progressTimer = setTimeout(() => {
            if (bar) bar.style.width = '82%';
        }, 120);
    }

    function resetProgressBar() {
        clearTimeout(progressTimer);
        if (!progressBar) return;
        progressBar.style.width = '0%';
        progressBar.style.opacity = '0';
    }

    // --- Service Worker Registration ---
    function registerServiceWorker() {
        if (!('serviceWorker' in navigator)) return;
        const swUrl = BASE_PATH + 'sw.js';
        navigator.serviceWorker.register(swUrl).then((reg) => {
            state.swReady = true;
            if (reg.waiting) {
                reg.waiting.postMessage({ type: 'SKIP_WAITING' });
            }
        }).catch(() => {});
    }

    // --- Cache Invalidation Hooks (Always Fresh Data) ---
    function installInvalidationHooks() {
        // 1. Form submissions invalidate cached pages
        document.addEventListener('submit', () => {
            clearPageCache();
        }, true);

        // 2. Logout links immediately wipe cached pages
        document.addEventListener('click', (event) => {
            const anchor = event.target.closest && event.target.closest('a[href]');
            if (!anchor) return;
            const href = anchor.getAttribute('href') || '';

            if (/logout\.php/i.test(href)) {
                clearPageCache();
                return;
            }

            // Show instant progress bar for eligible same-origin navigations
            if (
                event.defaultPrevented ||
                event.button !== 0 ||
                event.metaKey ||
                event.ctrlKey ||
                event.shiftKey ||
                event.altKey
            ) {
                return;
            }
            const url = isEligibleLink(anchor);
            if (url && url !== getCurrentCleanUrl()) {
                startProgressBar();
            }
        }, true);

        // 3. Intercept mutating fetch() calls (POST/PUT/DELETE/PATCH)
        if (typeof window.fetch === 'function' && !window.fetch.__smsWrapped) {
            const nativeFetch = window.fetch.bind(window);
            const wrappedFetch = function (input, init) {
                const method = String((init && init.method) || (input && input.method) || 'GET').toUpperCase();
                const promise = nativeFetch(input, init);
                if (method !== 'GET' && method !== 'HEAD') {
                    promise.then((res) => {
                        if (res && res.ok) clearPageCache();
                    }).catch(() => {});
                }
                return promise;
            };
            wrappedFetch.__smsWrapped = true;
            window.fetch = wrappedFetch;
        }
    }

    // --- Hover (Desktop) & Touchstart (Mobile) Prefetch ---
    function installInteractionPrefetch() {
        let hoverTimer = null;

        document.addEventListener('pointerenter', (event) => {
            if (!event.target || typeof event.target.closest !== 'function') return;
            const anchor = event.target.closest('a[href]');
            const url = isEligibleLink(anchor);
            if (!url || url === getCurrentCleanUrl()) return;
            clearTimeout(hoverTimer);
            hoverTimer = setTimeout(() => {
                preloadUrl(url, { highPriority: true });
            }, 40);
        }, true);

        document.addEventListener('touchstart', (event) => {
            if (!event.target || typeof event.target.closest !== 'function') return;
            const anchor = event.target.closest('a[href]');
            const url = isEligibleLink(anchor);
            if (!url || url === getCurrentCleanUrl()) return;
            preloadUrl(url, { highPriority: true });
        }, { capture: true, passive: true });
    }

    // --- Start Background Preloading ---
    function startBackgroundPreload() {
        const { all, priority } = collectNavUrls();
        if (all.length === 0) return;

        // Browser-native Speculation Rules (instant prerender in Chrome Desktop & Android)
        injectSpeculationRules(priority);

        // Cache the current page itself so coming back to Dashboard is instant too
        const currentUrl = getCurrentCleanUrl();
        if (currentUrl && !isExcludedUrl(currentUrl) && !isSaveData) {
            setTimeout(() => {
                if (!state.preloaded.has(currentUrl)) {
                    preloadUrl(currentUrl, { force: false });
                }
            }, 1500);
        }

        // Skip bulk background preloading if user enabled Data Saver
        if (isSaveData) return;

        enqueueUrls(all);
    }

    function init() {
        installInvalidationHooks();
        installInteractionPrefetch();
        registerServiceWorker();

        // Hide progress bar when page returns from mobile/desktop BFCache
        window.addEventListener('pageshow', resetProgressBar);

        const welcomeOverlay = document.getElementById('welcome-overlay');
        if (welcomeOverlay) {
            // Right after login: start preloading immediately while welcome animation plays!
            setTimeout(startBackgroundPreload, 150);
        } else {
            const schedule = window.requestIdleCallback
                ? (cb) => window.requestIdleCallback(cb, { timeout: 1200 })
                : (cb) => setTimeout(cb, 350);

            if (document.readyState === 'complete') {
                schedule(startBackgroundPreload);
            } else {
                window.addEventListener('load', () => schedule(startBackgroundPreload), { once: true });
            }
        }
    }

    // Public API for debugging or manual invalidation
    window.SMSPreloader = {
        preloadUrl,
        invalidate: invalidateUrl,
        clearCache: clearPageCache,
        getStats: () => ({
            preloadedCount: state.preloaded.size,
            inFlightCount: state.inFlight.size,
            queuedCount: state.queue.length,
            swReady: state.swReady,
            preloadedUrls: Array.from(state.preloaded),
        }),
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, { once: true });
    } else {
        init();
    }
})();

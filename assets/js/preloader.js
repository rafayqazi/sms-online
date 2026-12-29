/**
 * School Management System — Zero-Loading Keep-Alive Shell Engine
 *
 * Works on Desktop AND Mobile — over HTTP (192.168.x.x LAN), localhost, and HTTPS!
 * - Background preloads all key pages into isolated Keep-Alive views right after login.
 * - Switching between Dashboard, Students, Attendance, Fees, etc. is an instant
 *   0ms visibility swap with zero Tailwind re-compile, zero white flash, and zero JS conflicts.
 * - Automatically invalidates stale views when any form or POST/PUT/DELETE request runs.
 */
(function () {
    'use strict';

    if (window.__SMS_ZERO_LOADER_INIT__) return;
    window.__SMS_ZERO_LOADER_INIT__ = true;

    const BASE_PATH = (typeof APP_BASE_PATH !== 'undefined') ? APP_BASE_PATH : '';
    const IS_EMBED = (window.self !== window.top) || (window.location.search.indexOf('sms_embed=1') !== -1);
    // Capture the original document URL BEFORE any history.pushState changes window.location.href
    const INITIAL_BASE_URL = window.location.href;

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

    function normalizeCleanUrl(rawHref, base) {
        if (!rawHref || typeof rawHref !== 'string') return null;
        const trimmed = rawHref.trim();
        if (!trimmed || trimmed.startsWith('#') || trimmed.startsWith('javascript:') || trimmed.startsWith('mailto:') || trimmed.startsWith('tel:')) {
            return null;
        }
        try {
            const url = new URL(trimmed, base || window.location.href);
            if (url.origin !== window.location.origin) return null;
            url.hash = '';
            url.searchParams.delete('sms_embed');
            return url.toString();
        } catch (_) {
            return null;
        }
    }

    function toEmbedUrl(cleanUrl) {
        const url = new URL(cleanUrl);
        url.searchParams.set('sms_embed', '1');
        return url.toString();
    }

    function isExcludedUrl(urlStr) {
        if (!urlStr) return true;
        return EXCLUDED_PATTERNS.some((pattern) => pattern.test(urlStr));
    }

    function isEligibleAnchor(anchor, baseUrl) {
        if (!anchor || anchor.tagName !== 'A') return null;
        if (anchor.hasAttribute('download') || anchor.hasAttribute('data-no-preload') || anchor.hasAttribute('data-no-instant')) {
            return null;
        }
        const target = anchor.getAttribute('target');
        if (target && target !== '_self') return null;
        const rawHref = anchor.getAttribute('href');
        if (!rawHref) return null;
        const cleanUrl = normalizeCleanUrl(rawHref, baseUrl);
        if (!cleanUrl || isExcludedUrl(cleanUrl)) return null;
        return cleanUrl;
    }

    function getPathBasename(urlStr) {
        try {
            const p = new URL(urlStr).pathname;
            return p.substring(p.lastIndexOf('/') + 1) || 'index.php';
        } catch (_) {
            return '';
        }
    }

    // =========================================================================
    // EMBEDDED FRAME MODE (Child view running inside Parent Keep-Alive Shell)
    // =========================================================================
    if (IS_EMBED) {
        function notifyParent(type, payload) {
            try {
                if (window.parent && window.parent !== window && window.parent.location.origin === window.location.origin) {
                    window.parent.postMessage({ source: 'sms-embed', type, ...payload }, window.location.origin);
                }
            } catch (_) {}
        }

        // Sync dark mode from parent immediately
        try {
            const parentIsDark = window.parent.document.documentElement.classList.contains('dark');
            document.documentElement.classList.toggle('dark', parentIsDark);
        } catch (_) {}

        // Intercept clicks on links inside embedded view
        document.addEventListener('click', (event) => {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return;
            }
            const anchor = event.target.closest && event.target.closest('a[href]');
            if (!anchor) return;
            const rawHref = anchor.getAttribute('href') || '';
            if (/logout\.php/i.test(rawHref)) {
                event.preventDefault();
                notifyParent('logout', { url: normalizeCleanUrl(rawHref, window.location.href) });
                return;
            }
            const cleanUrl = isEligibleAnchor(anchor, window.location.href);
            if (!cleanUrl) return;
            event.preventDefault();
            notifyParent('navigate', { url: cleanUrl });
        }, true);

        // Invalidate sibling cached views on form submit
        document.addEventListener('submit', () => {
            notifyParent('dirty', { url: normalizeCleanUrl(window.location.href) });
        }, true);

        // Invalidate sibling cached views on mutating fetch calls
        if (typeof window.fetch === 'function' && !window.fetch.__smsWrapped) {
            const nativeFetch = window.fetch.bind(window);
            const wrapped = function (input, init) {
                const method = String((init && init.method) || (input && input.method) || 'GET').toUpperCase();
                const promise = nativeFetch(input, init);
                if (method !== 'GET' && method !== 'HEAD') {
                    promise.then((res) => {
                        if (res && res.ok) {
                            notifyParent('dirty', { url: normalizeCleanUrl(window.location.href) });
                        }
                    }).catch(() => {});
                }
                return promise;
            };
            wrapped.__smsWrapped = true;
            window.fetch = wrapped;
        }

        // Handle session expiration redirect inside frame
        if (/login\.php/i.test(window.location.pathname)) {
            notifyParent('session_expired', { url: window.location.href });
        }

        window.addEventListener('load', () => {
            notifyParent('loaded', {
                url: normalizeCleanUrl(window.location.href),
                title: document.title,
            });
        });
        return;
    }

    // =========================================================================
    // PARENT SHELL MODE (Owns single sidebar, header, bottom-nav & chat widget)
    // =========================================================================
    const initialUrl = normalizeCleanUrl(window.location.href);
    const initialContent = document.getElementById('app-page-content');
    const initialFooter = document.querySelector('main.main-content > footer');
    const mainEl = document.querySelector('main.main-content');
    const headerEl = mainEl ? mainEl.querySelector(':scope > header') : null;

    if (!mainEl || !initialContent) return;

    const connection = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
    const isSaveData = Boolean(connection && connection.saveData);
    const isSlowConnection = Boolean(connection && /(^|[^a-z])(2g|slow-2g)([^a-z]|$)/i.test(connection.effectiveType || ''));
    const isMobile = window.matchMedia && window.matchMedia('(max-width: 767px)').matches;
    const MAX_CONCURRENCY = (isMobile && isSlowConnection) ? 1 : (isMobile ? 2 : 3);
    const MAX_PRELOAD_FRAMES = isMobile ? 20 : 32;

    const state = {
        activeUrl: initialUrl,
        frames: new Map(), // cleanUrl -> { iframe, loaded, dirty, title, lastUsed }
        queue: [],
        activeWorkers: 0,
        dirtyTimestamp: 0,
    };

    // Container that holds all preloaded Keep-Alive frames seamlessly
    const viewStack = document.createElement('div');
    viewStack.id = 'sms-view-stack';
    viewStack.style.cssText = 'display:none; width:100%; min-width:0;';
    if (headerEl && headerEl.nextSibling) {
        mainEl.insertBefore(viewStack, headerEl.nextSibling);
    } else {
        mainEl.appendChild(viewStack);
    }

    // --- Top Progress Bar ---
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

    function startProgress() {
        const bar = ensureProgressBar();
        clearTimeout(progressTimer);
        bar.style.opacity = '1';
        bar.style.width = '40%';
        progressTimer = setTimeout(() => {
            if (bar) bar.style.width = '82%';
        }, 120);
    }

    function finishProgress() {
        clearTimeout(progressTimer);
        if (!progressBar) return;
        progressBar.style.width = '100%';
        setTimeout(() => {
            if (!progressBar) return;
            progressBar.style.opacity = '0';
            setTimeout(() => {
                if (progressBar) progressBar.style.width = '0%';
            }, 180);
        }, 90);
    }

    function getFrameHeight() {
        const headerH = headerEl ? Math.ceil(headerEl.getBoundingClientRect().height) : 64;
        return `calc(100dvh - ${headerH}px)`;
    }

    function resizeActiveFrames() {
        const h = getFrameHeight();
        state.frames.forEach((entry) => {
            if (entry.iframe) {
                entry.iframe.style.height = h;
            }
        });
    }
    window.addEventListener('resize', resizeActiveFrames, { passive: true });

    // --- Active Navigation Highlight Sync ---
    function syncNavHighlights(cleanUrl) {
        const page = getPathBasename(cleanUrl);
        const isDashboard = page === 'index.php' || page === 'teacher_dashboard.php';

        // Sidebar links (always resolve against parent shell's original URL!)
        document.querySelectorAll('#sidebar nav a[href]').forEach((a) => {
            const hrefUrl = normalizeCleanUrl(a.getAttribute('href'), INITIAL_BASE_URL);
            if (!hrefUrl) return;
            const linkPage = getPathBasename(hrefUrl);
            const active = (hrefUrl === cleanUrl) || (isDashboard && (linkPage === 'index.php' || linkPage === 'teacher_dashboard.php'));
            a.classList.toggle('bg-indigo-50', active);
            a.classList.toggle('text-indigo-600', active);
            if (active) {
                a.setAttribute('aria-current', 'page');
            } else {
                a.removeAttribute('aria-current');
            }
        });

        // Mobile bottom nav links
        const mobileGroups = {
            'Dashboard': ['index.php', 'teacher_dashboard.php'],
            'Students': ['students.php', 'student_form.php', 'quick_admission.php', 'student_profile.php', 'promote_students.php', 'alumni.php'],
            'Attendance': ['attendance.php', 'attendance_view.php', 'attendance_details.php', 'teacher_attendance.php', 'teacher_attendance_view.php'],
            'Fees': ['fees.php', 'print_fee_collection_report.php', 'print_fee_history.php', 'print_alumni_fees_report.php'],
        };
        document.querySelectorAll('.mobile-bottom-nav a[href]').forEach((a) => {
            const label = (a.textContent || '').trim();
            const group = mobileGroups[label];
            const active = group ? group.includes(page) : (normalizeCleanUrl(a.getAttribute('href'), INITIAL_BASE_URL) === cleanUrl);
            a.classList.toggle('active', active);
            if (active) {
                a.setAttribute('aria-current', 'page');
            } else {
                a.removeAttribute('aria-current');
            }
        });
    }

    function closeMobileSidebar() {
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('sidebar-overlay');
        if (sidebar && isMobile) {
            sidebar.classList.add('-translate-x-full');
        }
        if (overlay && isMobile) {
            overlay.classList.add('hidden');
        }
    }

    function syncDarkModeToFrames() {
        const isDark = document.documentElement.classList.contains('dark');
        state.frames.forEach((entry) => {
            try {
                if (entry.iframe && entry.iframe.contentDocument && entry.iframe.contentDocument.documentElement) {
                    entry.iframe.contentDocument.documentElement.classList.toggle('dark', isDark);
                }
            } catch (_) {}
        });
    }

    // Watch parent <html> class changes for Dark Mode sync
    const themeObserver = new MutationObserver(syncDarkModeToFrames);
    themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });

    // --- Create / Preload a Keep-Alive Frame ---
    function ensureFrame(cleanUrl, options) {
        const opts = options || {};
        if (!cleanUrl || isExcludedUrl(cleanUrl) || cleanUrl === initialUrl) return null;

        let entry = state.frames.get(cleanUrl);
        if (entry) {
            if (opts.forceReload && entry.iframe) {
                entry.loaded = false;
                entry.dirty = false;
                entry.iframe.src = toEmbedUrl(cleanUrl);
            }
            return entry;
        }

        const iframe = document.createElement('iframe');
        iframe.setAttribute('loading', 'eager');
        iframe.setAttribute('title', getPathBasename(cleanUrl));
        iframe.style.cssText = [
            'display:none',
            'width:100%',
            `height:${getFrameHeight()}`,
            'border:0',
            'background:transparent',
        ].join(';');

        entry = {
            iframe,
            loaded: false,
            dirty: false,
            title: document.title,
            lastUsed: 0,
            onLoadCallbacks: [],
        };

        iframe.addEventListener('load', () => {
            entry.loaded = true;
            entry.dirty = false;
            try {
                const win = iframe.contentWindow;
                if (win && /login\.php/i.test(win.location.pathname)) {
                    window.location.href = win.location.href;
                    return;
                }
                if (iframe.contentDocument && iframe.contentDocument.title) {
                    entry.title = iframe.contentDocument.title;
                }
                const isDark = document.documentElement.classList.contains('dark');
                if (iframe.contentDocument && iframe.contentDocument.documentElement) {
                    iframe.contentDocument.documentElement.classList.toggle('dark', isDark);
                }
            } catch (_) {}

            if (state.activeUrl === cleanUrl) {
                document.title = entry.title || document.title;
                finishProgress();
            }

            const cbs = entry.onLoadCallbacks.splice(0);
            cbs.forEach((cb) => { try { cb(); } catch (_) {} });
        });

        viewStack.appendChild(iframe);
        state.frames.set(cleanUrl, entry);

        if (opts.startNow) {
            // Remove from queue if it was waiting so it doesn't get loaded twice
            const qIdx = state.queue.indexOf(cleanUrl);
            if (qIdx !== -1) state.queue.splice(qIdx, 1);

            state.activeWorkers++;
            const onDone = () => {
                state.activeWorkers = Math.max(0, state.activeWorkers - 1);
                setTimeout(drainQueue, isMobile ? 40 : 15);
            };
            entry.onLoadCallbacks.push(onDone);
            iframe.src = toEmbedUrl(cleanUrl);
        }

        return entry;
    }

    function markAllFramesDirty(exceptUrl) {
        state.dirtyTimestamp = Date.now();
        state.frames.forEach((entry, url) => {
            if (url !== exceptUrl) {
                entry.dirty = true;
            }
        });
    }

    // --- Instant 0ms View Switch ---
    function navigate(rawUrl, options) {
        const opts = options || {};
        const cleanUrl = normalizeCleanUrl(rawUrl);
        if (!cleanUrl || isExcludedUrl(cleanUrl)) {
            if (rawUrl) window.location.href = rawUrl;
            return;
        }

        closeMobileSidebar();

        if (!opts.fromPopState && cleanUrl !== state.activeUrl) {
            window.history.pushState({ smsUrl: cleanUrl }, '', cleanUrl);
        }

        state.activeUrl = cleanUrl;
        syncNavHighlights(cleanUrl);

        // Switching back to the initial Dashboard/Page (0.00ms!)
        if (cleanUrl === initialUrl) {
            viewStack.style.display = 'none';
            state.frames.forEach((entry) => {
                entry.iframe.style.display = 'none';
            });
            initialContent.style.display = '';
            if (initialFooter) initialFooter.style.display = '';
            if (headerEl) headerEl.style.marginBottom = '';
            document.title = window.__SMS_INITIAL_TITLE__ || document.title;
            finishProgress();
            window.scrollTo({ top: 0, behavior: 'auto' });
            return;
        }

        // Hide initial content, reveal Keep-Alive stack
        initialContent.style.display = 'none';
        if (initialFooter) initialFooter.style.display = 'none';
        if (headerEl) headerEl.style.marginBottom = '0';
        viewStack.style.display = 'block';

        let entry = state.frames.get(cleanUrl);
        const alreadyLoaded = Boolean(entry && entry.loaded);

        if (!entry) {
            entry = ensureFrame(cleanUrl, { startNow: true });
        } else if (!entry.iframe.src) {
            const qIdx = state.queue.indexOf(cleanUrl);
            if (qIdx !== -1) state.queue.splice(qIdx, 1);
            startProgress();
            entry.iframe.src = toEmbedUrl(cleanUrl);
        }

        // Hide all other frames, show target frame INSTANTLY (0ms!)
        state.frames.forEach((other, url) => {
            other.iframe.style.display = (url === cleanUrl) ? 'block' : 'none';
        });

        entry.iframe.style.height = getFrameHeight();
        entry.lastUsed = Date.now();

        if (alreadyLoaded) {
            document.title = entry.title || document.title;
            finishProgress();
            // If data changed on another page, refresh silently in background next idle
            if (entry.dirty) {
                entry.dirty = false;
                setTimeout(() => {
                    if (entry.iframe && entry.iframe.contentWindow) {
                        try { entry.iframe.contentWindow.location.reload(); } catch (_) {}
                    }
                }, 80);
            }
        } else {
            startProgress();
        }
    }

    // --- Background Preloading Queue ---
    function collectPriorityUrls() {
        const priority = [];
        const secondary = [];

        document.querySelectorAll('.mobile-bottom-nav a[href]').forEach((a) => {
            const url = isEligibleAnchor(a, INITIAL_BASE_URL);
            if (url) priority.push(url);
        });

        document.querySelectorAll('#sidebar nav a[href]').forEach((a) => {
            const url = isEligibleAnchor(a, INITIAL_BASE_URL);
            if (!url) return;
            if (/(?:students|attendance|fees|manage_classes|results|view_results|messages|teacher_profile|parents|promote_students|alumni|certificates|book_bank|inventory|expenses|settings)\.php/i.test(url)) {
                priority.push(url);
            } else {
                secondary.push(url);
            }
        });

        // Also include feature search pages so keyboard/search jumps are instant too
        const featureSearchData = document.getElementById('feature-search-data');
        if (featureSearchData && featureSearchData.textContent) {
            try {
                const items = JSON.parse(featureSearchData.textContent);
                if (Array.isArray(items)) {
                    items.forEach((item) => {
                        const url = normalizeCleanUrl(item && item.url, INITIAL_BASE_URL);
                        if (url && !isExcludedUrl(url)) secondary.push(url);
                    });
                }
            } catch (_) {}
        }

        const unique = [];
        const seen = new Set();
        priority.concat(secondary).forEach((u) => {
            if (u && u !== initialUrl && !seen.has(u)) {
                seen.add(u);
                unique.push(u);
            }
        });

        return unique.slice(0, MAX_PRELOAD_FRAMES);
    }

    function drainQueue() {
        while (state.activeWorkers < MAX_CONCURRENCY && state.queue.length > 0) {
            const nextUrl = state.queue.shift();
            if (!nextUrl || state.frames.has(nextUrl) || nextUrl === initialUrl) continue;
            ensureFrame(nextUrl, { startNow: true });
        }
    }

    function startBackgroundPreload() {
        if (isSaveData) return;
        const urls = collectPriorityUrls();
        urls.forEach((u) => {
            if (!state.frames.has(u) && !state.queue.includes(u)) {
                state.queue.push(u);
            }
        });
        drainQueue();
    }

    // --- Listen to Embedded Frames ---
    window.addEventListener('message', (event) => {
        if (event.origin !== window.location.origin) return;
        const data = event.data;
        if (!data || data.source !== 'sms-embed') return;

        if (data.type === 'navigate' && data.url) {
            navigate(data.url);
        } else if (data.type === 'logout' && data.url) {
            clearAllViews();
            window.location.href = data.url;
        } else if (data.type === 'session_expired' && data.url) {
            window.location.href = data.url;
        } else if (data.type === 'dirty') {
            markAllFramesDirty(data.url);
        } else if (data.type === 'loaded' && data.url) {
            const entry = state.frames.get(data.url);
            if (entry) {
                entry.loaded = true;
                entry.title = data.title || entry.title;
                if (state.activeUrl === data.url) {
                    document.title = entry.title;
                    finishProgress();
                }
            }
        }
    });

    // --- Intercept Parent Shell Navigation Clicks ---
    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }
        const anchor = event.target.closest && event.target.closest('a[href]');
        if (!anchor) return;
        const rawHref = anchor.getAttribute('href') || '';
        if (/logout\.php/i.test(rawHref)) {
            clearAllViews();
            event.preventDefault();
            window.location.href = normalizeCleanUrl(rawHref, INITIAL_BASE_URL) || rawHref;
            return;
        }
        const cleanUrl = isEligibleAnchor(anchor, INITIAL_BASE_URL);
        if (!cleanUrl) {
            // Even for excluded same-origin links (backup, print, etc.), resolve against INITIAL_BASE_URL
            // so history.pushState never turns them into /pages/pages/... 404 errors.
            const fallbackUrl = normalizeCleanUrl(rawHref, INITIAL_BASE_URL);
            if (fallbackUrl && anchor.getAttribute('target') !== '_blank') {
                event.preventDefault();
                window.location.href = fallbackUrl;
            }
            return;
        }
        event.preventDefault();
        navigate(cleanUrl);
    }, true);

    // --- Hover (Desktop) & Touchstart (Mobile) Instant Preload ---
    document.addEventListener('pointerenter', (event) => {
        if (!event.target || typeof event.target.closest !== 'function') return;
        const anchor = event.target.closest('a[href]');
        const cleanUrl = isEligibleAnchor(anchor, INITIAL_BASE_URL);
        if (!cleanUrl || cleanUrl === initialUrl || state.frames.has(cleanUrl)) return;
        ensureFrame(cleanUrl, { startNow: true });
    }, true);

    document.addEventListener('touchstart', (event) => {
        if (!event.target || typeof event.target.closest !== 'function') return;
        const anchor = event.target.closest('a[href]');
        const cleanUrl = isEligibleAnchor(anchor, INITIAL_BASE_URL);
        if (!cleanUrl || cleanUrl === initialUrl || state.frames.has(cleanUrl)) return;
        ensureFrame(cleanUrl, { startNow: true });
    }, { capture: true, passive: true });

    // --- Parent Form / Fetch Mutation Hooks ---
    document.addEventListener('submit', () => {
        markAllFramesDirty(initialUrl);
    }, true);

    if (typeof window.fetch === 'function' && !window.fetch.__smsWrapped) {
        const nativeFetch = window.fetch.bind(window);
        const wrapped = function (input, init) {
            const method = String((init && init.method) || (input && input.method) || 'GET').toUpperCase();
            const promise = nativeFetch(input, init);
            if (method !== 'GET' && method !== 'HEAD') {
                promise.then((res) => {
                    if (res && res.ok) markAllFramesDirty(initialUrl);
                }).catch(() => {});
            }
            return promise;
        };
        wrapped.__smsWrapped = true;
        window.fetch = wrapped;
    }

    // --- Browser Back / Forward ---
    window.addEventListener('popstate', (event) => {
        const targetUrl = (event.state && event.state.smsUrl) || normalizeCleanUrl(window.location.href);
        if (targetUrl && !isExcludedUrl(targetUrl)) {
            navigate(targetUrl, { fromPopState: true });
        }
    });

    function clearAllViews() {
        state.queue.length = 0;
        state.frames.forEach((entry) => {
            if (entry.iframe && entry.iframe.parentNode) {
                entry.iframe.parentNode.removeChild(entry.iframe);
            }
        });
        state.frames.clear();
        if (navigator.serviceWorker && navigator.serviceWorker.controller) {
            navigator.serviceWorker.controller.postMessage({ type: 'INVALIDATE_PAGE_CACHE' });
        }
        if ('caches' in window) {
            caches.delete('sms-pages-v1').catch(() => {});
        }
    }

    function registerServiceWorker() {
        if (!('serviceWorker' in navigator)) return;
        // Service Workers only work on HTTPS or localhost (silently skip LAN HTTP)
        const isSecure = window.isSecureContext || /^(localhost|127\.0\.0\.1)$/i.test(window.location.hostname);
        if (!isSecure) return;
        const swUrl = new URL(BASE_PATH + 'sw.js', INITIAL_BASE_URL).toString();
        navigator.serviceWorker.register(swUrl).catch(() => {});
    }

    function normalizeShellAnchorUrls() {
        const selectors = [
            '#sidebar a[href]',
            '.mobile-bottom-nav a[href]',
            'main.main-content > header a[href]',
            '#admissionModal a[href]',
            'main.main-content > footer a[href]',
        ];
        document.querySelectorAll(selectors.join(',')).forEach((a) => {
            const rawHref = a.getAttribute('href');
            if (!rawHref) return;
            const trimmed = rawHref.trim();
            if (!trimmed || trimmed.startsWith('#') || trimmed.startsWith('javascript:') || trimmed.startsWith('mailto:') || trimmed.startsWith('tel:') || trimmed.startsWith('http://') || trimmed.startsWith('https://')) {
                return;
            }
            try {
                const resolved = new URL(trimmed, INITIAL_BASE_URL);
                if (resolved.origin === window.location.origin) {
                    a.setAttribute('href', resolved.pathname + resolved.search + resolved.hash);
                }
            } catch (_) {}
        });
    }

    function init() {
        window.__SMS_INITIAL_TITLE__ = document.title;
        normalizeShellAnchorUrls();
        window.history.replaceState({ smsUrl: initialUrl }, '', initialUrl);
        registerServiceWorker();

        // Start preloading immediately — don't wait for external images/fonts to finish!
        const welcomeOverlay = document.getElementById('welcome-overlay');
        if (welcomeOverlay) {
            setTimeout(startBackgroundPreload, 100);
        } else {
            setTimeout(startBackgroundPreload, 150);
        }
    }

    window.SMSPreloader = {
        navigate,
        preloadUrl: (url) => ensureFrame(normalizeCleanUrl(url), { startNow: true }),
        clearCache: clearAllViews,
        markDirty: markAllFramesDirty,
        getStats: () => {
            const loaded = [];
            const loading = [];
            state.frames.forEach((entry, url) => {
                if (entry.loaded) loaded.push(url);
                else loading.push(url);
            });
            return {
                mode: 'keep-alive-shell',
                loadedCount: loaded.length,
                loadingCount: loading.length,
                queuedCount: state.queue.length,
                loadedUrls: loaded,
                loadingUrls: loading,
            };
        },
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, { once: true });
    } else {
        init();
    }
})();

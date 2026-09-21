/**
 * =====================================================================
 * RESIDENT PORTAL SERVICE WORKER  modules/resident/sw.js
 * =====================================================================
 * Scope is this file's own folder (modules/resident/ and everything
 * under it)  the browser's default service worker scope rule, so this
 * never touches the staff Record Management System.
 *
 * Deliberately narrow: only caches this app's own static files under
 * /assets/ (CSS/JS/images), cache-first with a network fallback that
 * re-caches on success. Every PHP-rendered page (announcements,
 * document requests, the tracker, forms, anything reading $pdo) is
 * left alone  network-only, no respondWith()  because that content is
 * per-request/per-session and stale HTML would be actively wrong, not
 * just outdated. /uploads/ is excluded on purpose too: gov-ID photos
 * and profile pics are private, and this is a shared-scope cache.
 * =====================================================================
 */

const CACHE_NAME = 'barangay-portal-assets-v1';

self.addEventListener('install', function () {
    self.skipWaiting();
});

self.addEventListener('activate', function (event) {
    event.waitUntil(
        caches.keys().then(function (names) {
            return Promise.all(
                names
                    .filter(function (name) { return name !== CACHE_NAME; })
                    .map(function (name) { return caches.delete(name); })
            );
        })
    );
    self.clients.claim();
});

self.addEventListener('fetch', function (event) {
    if (event.request.method !== 'GET') {
        return; // never intercept form submissions
    }

    const url = new URL(event.request.url);
    if (url.pathname.indexOf('/assets/') === -1) {
        return; // not a static asset  let the browser handle it normally
    }

    event.respondWith(
        caches.open(CACHE_NAME).then(function (cache) {
            return cache.match(event.request).then(function (cached) {
                const fetchPromise = fetch(event.request).then(function (response) {
                    if (response.ok) {
                        cache.put(event.request, response.clone());
                    }
                    return response;
                });
                return cached || fetchPromise;
            });
        })
    );
});

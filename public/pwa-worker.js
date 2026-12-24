/* No authenticated responses or mutation requests are stored. */
const CACHE = 'gdh-pwa-offline-v5';
const OFFLINE = '/pwa/offline.html';
const POSTER_CACHE = 'gdh-workout-posters-v1';
const MAX_POSTERS = 96;
const NAVIGATION_TIMEOUT = 20000;
const POSTER_PATH = /^\/build\/workout-posters\/[a-f0-9]{24}\.webp$/;
self.addEventListener('install', event => {
    event.waitUntil(caches.open(CACHE).then(cache => cache.add(new Request(OFFLINE, {cache: 'reload'}))).catch(error => { console.warn('Offline page unavailable', error); }));
});
self.addEventListener('activate', event => {
    event.waitUntil((async () => {
        for (const key of await caches.keys()) {
            if (key.startsWith('gdh-pwa-offline-') && key !== CACHE) await caches.delete(key);
            if (key.startsWith('gdh-workout-posters-') && key !== POSTER_CACHE) await caches.delete(key);
        }
        await self.clients.claim();
    })());
});
self.addEventListener('message', event => {
    if (event.data === 'SKIP_WAITING') self.skipWaiting();
});
// Only public, same-origin, content-addressed WebP assets are cached.
// Never cache exercise MP4s, authenticated requests or failed image responses.
async function workoutPoster(request) {
    let cache;
    try {
        cache = await caches.open(POSTER_CACHE);
        const cached = await cache.match(request);
        if (cached) return { response: cached, write: Promise.resolve() };
    } catch (error) {
        cache = null;
    }

    const response = await fetch(request, { credentials: 'omit', redirect: 'error' });
    let write = Promise.resolve();
    if (cache && response.ok && response.status === 200 && !response.redirected
        && /^image\/webp(?:;|$)/i.test(response.headers.get('content-type') || '')
        && !/(?:private|no-store)/i.test(response.headers.get('cache-control') || '')) {
        const copy = response.clone();
        write = (async () => {
            await cache.put(request, copy);
            const keys = await cache.keys();
            for (const key of keys.slice(0, Math.max(0, keys.length - MAX_POSTERS))) {
                await cache.delete(key);
            }
        })().catch(() => {});
    }
    return { response, write };
}

// Authenticated navigation is always network-first; only the public offline shell is stored.
async function navigate(request) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), NAVIGATION_TIMEOUT);
    try {
        return await fetch(request, {cache: 'no-store', signal: controller.signal});
    } catch (_) {
        let offline;
        try { offline = await caches.match(OFFLINE); } catch (_) {}
        if (offline) {
            return new Response(offline.body, {
                status: 503,
                headers: {'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store'}
            });
        }
        return new Response('Connection unavailable. Reconnect and try again.', {
            status: 503, headers: {'Content-Type': 'text/plain; charset=utf-8', 'Cache-Control': 'no-store'}
        });
    } finally {
        clearTimeout(timer);
    }
}

self.addEventListener('fetch', event => {
    const request = event.request;
    if (request.method !== 'GET') return;
    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;
    if (request.destination === 'image' && !url.search && POSTER_PATH.test(url.pathname)) {
        const poster = workoutPoster(request);
        event.respondWith(poster.then(result => result.response));
        event.waitUntil(poster.then(result => result.write).catch(() => {}));
        return;
    }
    if (request.mode !== 'navigate') return;
    const legacy = /^\/app\/(portal|trainer|pwa)(\/|$)/.test(url.pathname);
    const branded = /^\/app\/[^/]+\/(member|trainer)(\/login)?\/?$/.test(url.pathname);
    if (!legacy && !branded) return;
    event.respondWith(navigate(request));
});

self.addEventListener('push', event => {
    if (!event.data) return;
    const message = event.data.json();
    const local = path => typeof path === 'string' && new URL(path, self.location.origin).origin === self.location.origin;
    if (!local(message.url)) return;
    event.waitUntil(self.registration.showNotification(message.title, {
        body: message.body, tag: message.tag, data: {url:message.url},
        icon: local(message.icon) ? message.icon : undefined,
        image: local(message.image) ? message.image : undefined
    }));
});
self.addEventListener('notificationclick', event => {
    event.notification.close();
    const path = event.notification.data?.url;
    if (!path) return;
    const target = new URL(path, self.location.origin);
    if (target.origin === self.location.origin && target.pathname === '/app/portal/alerts') {
        event.waitUntil(self.clients.openWindow(target.href));
    }
});

/*
 * Attendly service worker.
 *
 * It keeps only files that are the same for everyone: built scripts, styles, fonts,
 * icons and the offline page. API replies, pages, documents, payslips and photos are
 * never stored, and no request is ever queued or sent again later.
 *
 * The page registers it as /sw.js?v=<build>, so every build gets a fresh cache.
 */
const PREFIX = 'attendly-static-';
const CACHE = PREFIX + (new URL(self.location.href).searchParams.get('v') || 'dev');
const OFFLINE_PAGE = '/offline.html';

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE)
            .then((cache) => cache.addAll([OFFLINE_PAGE, '/icons/icon-192.png']))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => key.startsWith(PREFIX) && key !== CACHE).map((key) => caches.delete(key))))
            .then(() => self.clients.claim())
    );
});

const isStaticFile = (url) => url.origin === self.location.origin
    && (url.pathname.startsWith('/build/assets/') || url.pathname.startsWith('/icons/'));

self.addEventListener('fetch', (event) => {
    const { request } = event;

    if (request.method !== 'GET') return;

    if (request.mode === 'navigate') {
        const { pathname } = new URL(request.url);
        if (pathname.startsWith('/api/')) return;
        // Always the network. The page itself is not stored.
        event.respondWith(fetch(request).catch(() => caches.match(OFFLINE_PAGE)));
        return;
    }

    if (isStaticFile(new URL(request.url))) {
        event.respondWith(fromCacheOrNetwork(request));
    }
});

async function fromCacheOrNetwork(request) {
    const cache = await caches.open(CACHE);
    const stored = await cache.match(request);
    if (stored) return stored;

    const response = await fetch(request);
    const type = response.headers.get('Content-Type') || '';
    if (response.status === 200 && response.type === 'basic' && !type.includes('text/html')) {
        await cache.put(request, response.clone());
    }

    return response;
}

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const path = event.notification.data?.path;
    const target = new URL(typeof path === 'string' ? path : '/notifications', self.location.origin);
    if (target.origin !== self.location.origin) return;

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
            const open = windows.find((client) => 'focus' in client);
            return open ? open.focus().then((client) => client.navigate(target.href)) : self.clients.openWindow(target.href);
        })
    );
});

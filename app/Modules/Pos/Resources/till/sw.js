// Till service worker: keeps the till's own files so it opens and sells with no internet.
// The API (/api/pos/...) is never cached: sales go through the till's outbox instead.
const CACHE = 'till-__VERSION__';
const FILES = ['/pos', '/pos/assets/till.js', '/pos/assets/till.css', '/pos/assets/db.js', '/pos/assets/gst.js', '/pos/manifest.webmanifest'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(FILES)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) => Promise.all(keys.filter((k) => k.startsWith('till-') && k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const url = new URL(event.request.url);
    if (event.request.method !== 'GET' || url.origin !== location.origin || url.pathname.startsWith('/api/')) return;
    if (url.pathname === '/pos' || url.pathname.startsWith('/pos/')) {
        // Network first (a new version arrives as soon as the till is online), the saved copy when offline.
        event.respondWith(
            fetch(event.request)
                .then((res) => {
                    if (res.ok) {
                        const copy = res.clone();
                        caches.open(CACHE).then((cache) => cache.put(url.pathname === '/pos' ? '/pos' : event.request, copy));
                    }
                    return res;
                })
                .catch(() => caches.match(url.pathname === '/pos' ? '/pos' : event.request, { ignoreSearch: true })),
        );
    }
});

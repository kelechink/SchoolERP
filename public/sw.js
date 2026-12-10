// FigureEdu service worker: network first; if the network fails, serve the
// last copy of a page that works offline (register and score grid) and the
// built assets. Nothing else is cached, so private pages are not kept.
const CACHE = 'figureedu-v2';
const OFFLINE_PAGES = [/^\/attendance\/[^/]+$/, /^\/results\/grid\//, /^\/store\/pickup$/];

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(
    caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()),
));

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (url.origin !== location.origin) return;

    const isAsset = url.pathname.startsWith('/build/');
    const isOfflinePage = req.mode === 'navigate' && OFFLINE_PAGES.some((re) => re.test(url.pathname));
    if (!isAsset && !isOfflinePage) return;

    event.respondWith(
        fetch(req).then((res) => {
            if (res.ok) {
                const copy = res.clone();
                caches.open(CACHE).then((c) => c.put(req, copy));
            }
            return res;
        }).catch(() => caches.match(req).then((hit) => hit || new Response('You are offline and this page has not been opened on this device before.', { status: 503, headers: { 'Content-Type': 'text/plain' } }))),
    );
});

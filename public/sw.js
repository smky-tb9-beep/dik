// Minimal service worker: caches static shell assets and keeps key public pages readable on flaky mobile data.
const CACHE = 'dis-v3'; // v3: new Lehar orb; v2 dropped donor pages (phone numbers)
const SHELL = [
  './style.css',
  './assistant.js',
  './orb.js',
  './img/lehar.webp',
  './search.js',
  './prayer.js',
  './icon.svg',
  './manifest.webmanifest'
];

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll(SHELL)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
  e.waitUntil(
    caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (e) => {
  const req = e.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;
  // Never cache admin, auth, or API endpoints
  if (/\/(admin|account|donors|blood|post_|login|logout|register|forgot|reset|my|add|claim|suggest|ask|listen|proof|search_suggest|download)/i.test(url.pathname)) return;

  if (req.mode === 'navigate') {
    // Network-first for HTML pages so prayer times/mandi rates stay fresh, falling back to cache offline
    e.respondWith(
      fetch(req).then((res) => {
        if (res.ok) {
          const copy = res.clone();
          caches.open(CACHE).then((c) => c.put(req, copy));
        }
        return res;
      }).catch(() => caches.match(req))
    );
    return;
  }

  // Stale-while-revalidate for static assets
  if (/\.(css|js|svg|webmanifest|jpg|png|webp)$/i.test(url.pathname)) {
    e.respondWith(
      caches.match(req).then((cached) => {
        const fresh = fetch(req).then((res) => {
          if (res.ok) {
            const copy = res.clone();
            caches.open(CACHE).then((c) => c.put(req, copy));
          }
          return res;
        }).catch(() => cached);
        return cached || fresh;
      })
    );
  }
});

// Service worker. Only the files listed here are ever stored: design, scripts,
// icons, the empty login page and the offline page. Dashboards and /api answers
// contain personal data, so they always go to the network and are never cached.
const CACHE = 'salla-v10'; // change when a file is added or removed
const FILES = [
  '/', '/offline.html', '/manifest.json', '/css/style.css', '/fonts/archivo.woff2',
  '/icons/mark.svg', '/icons/sprite.svg', '/icons/icon-192.png',
  '/js/core.js', '/js/auth.js', '/js/offline.js', '/js/client.js', '/js/scanner.js',
  '/js/admin/main.js', '/js/admin/shared.js', '/js/admin/dashboard.js', '/js/admin/members.js', '/js/admin/trainers.js',
  '/js/admin/payments.js', '/js/admin/attendance.js', '/js/admin/plans.js', '/js/admin/account.js',
  '/vendor/qrcode.js', '/vendor/jsQR.js',
];

self.addEventListener('install', e => {
  e.waitUntil(caches.open(CACHE)
    .then(c => c.addAll(FILES.map(f => new Request(f, { cache: 'reload' }))))
    .then(() => self.skipWaiting()));
});

self.addEventListener('activate', e => {
  e.waitUntil(caches.keys()
    .then(keys => Promise.all(keys.filter(k => k !== CACHE).map(k => caches.delete(k))))
    .then(() => self.clients.claim()));
});

self.addEventListener('fetch', e => {
  const { request } = e;
  const url = new URL(request.url);
  if (request.method !== 'GET' || url.origin !== location.origin) return;

  if (FILES.includes(url.pathname)) {
    // Network first, so an update is visible at once; the copy is for bad connections.
    e.respondWith(fetch(request).then(res => {
      if (res.ok && !res.redirected) {
        const copy = res.clone();
        e.waitUntil(caches.open(CACHE).then(c => c.put(url.pathname, copy)));
      }
      return res;
    }).catch(() => caches.match(url.pathname, { cacheName: CACHE }).then(hit => hit ?? Response.error())));
  } else if (request.mode === 'navigate') {
    e.respondWith(fetch(request).catch(() => caches.match('/offline.html', { cacheName: CACHE })));
  }
  // Everything else (the API) is not touched by the service worker.
});

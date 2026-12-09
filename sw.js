// Service worker: ruan skedarët statikë (shell) që aplikacioni të hapet shpejt.
// Të dhënat (api.php) kërkojnë gjithmonë internet dhe nuk ruhen në cache.
const CACHE = 'salla-v3';
const SHELL = ['./', 'index.html', 'admin.html', 'style.css', 'client.js', 'admin.js', 'manifest.json', 'icon-192.png', 'icon-512.png'];

self.addEventListener('install', e => {
  e.waitUntil(caches.open(CACHE).then(c => c.addAll(SHELL)));
  self.skipWaiting();
});
self.addEventListener('activate', e => {
  e.waitUntil(caches.keys().then(keys => Promise.all(keys.filter(k => k !== CACHE).map(k => caches.delete(k)))));
  self.clients.claim();
});
self.addEventListener('fetch', e => {
  const url = new URL(e.request.url);
  if (e.request.method !== 'GET' || url.origin !== location.origin || url.pathname.endsWith('api.php')) return;
  // Së pari rrjeti (që ndryshimet të shfaqen), nëse s'ka internet merret nga cache
  e.respondWith(
    fetch(e.request, {cache: 'no-cache'}).then(res => {
      const copy = res.clone();
      caches.open(CACHE).then(c => c.put(e.request, copy));
      return res;
    }).catch(() => caches.match(e.request))
  );
});

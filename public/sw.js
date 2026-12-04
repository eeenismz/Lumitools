/* Lumitools service worker.
   - Precaches the app shell under a versioned cache name. Bump SHELL_VERSION whenever a shell file changes,
     otherwise phones keep the old shell (cache-first).
   - Shell requests are served cache-first.
   - Requests to api/ are NEVER cached: they always go to the network, so data is never stale by accident.
   - All paths are relative to this file, so it works under any subfolder (/apps/lumitools/ or local dev). */

var SHELL_VERSION = 'v2';
var CACHE = 'lumitools-shell-' + SHELL_VERSION;
var SHELL = [
  './',
  'index.html',
  'manifest.webmanifest',
  'css/app.css',
  'js/store.js',
  'js/api.js',
  'js/buildcheck.js',
  'js/app.js',
  'js/views/home.js',
  'js/views/character.js',
  'js/views/gear-sheet.js',
  'js/views/settings.js',
  'icons/icon-192.png',
  'icons/icon-512.png',
  'icons/icon-maskable-512.png',
  'icons/apple-touch-icon.png'
];

self.addEventListener('install', function (event) {
  // Resolve each path against this file's own URL, not the page URL.
  var urls = SHELL.map(function (p) { return new URL(p, self.location.href).href; });
  // cache: 'reload' skips the HTTP/edge cache, so a new version never stores an old copy of a shell file.
  var requests = urls.map(function (u) { return new Request(u, { cache: 'reload' }); });
  event.waitUntil(
    caches.open(CACHE)
      .then(function (cache) { return cache.addAll(requests); })
      .then(function () { return self.skipWaiting(); })
  );
});

self.addEventListener('activate', function (event) {
  // Delete old shell caches from previous versions.
  event.waitUntil(
    caches.keys()
      .then(function (keys) {
        return Promise.all(keys.filter(function (k) {
          return k.indexOf('lumitools-shell-') === 0 && k !== CACHE;
        }).map(function (k) { return caches.delete(k); }));
      })
      .then(function () { return self.clients.claim(); })
  );
});

self.addEventListener('fetch', function (event) {
  var req = event.request;
  if (req.method !== 'GET') return;
  var url = new URL(req.url);
  if (url.origin !== self.location.origin) return;
  // Never cache or serve API responses from cache.
  if (url.pathname.indexOf('/api/') !== -1) return;
  event.respondWith(
    // ignoreSearch so ?v=... style query strings still hit the precached file.
    caches.match(req, { ignoreSearch: true }).then(function (hit) {
      return hit || fetch(req);
    })
  );
});

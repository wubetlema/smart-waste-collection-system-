/* Offline app shell. Authenticated API responses and user records are never cached. */
// Increment this version whenever the application shell changes.
const CACHE_NAME = 'swk-app-shell-v6';
const APP_ROOT = new URL('./', self.registration.scope);
const SHELL_FILES = [
  'index.html',
  'pages/login.html',
  'pages/register.html',
  'pages/reset-password.html',
  'pages/terms.html',
  'pages/privacy.html',
  'pages/admin-dashboard.html',
  'pages/collector-dashboard.html',
  'pages/citizen-dashboard.html',
  'js/main.js',
  'js/admin.js',
  'js/offline-store.js',
  'js/collector-reports.js',
  'js/citizen-history.js',
  'js/i18n.js',
  'css/style.css',
  'vendor/bootstrap/bootstrap.min.css',
  'vendor/bootstrap/bootstrap.bundle.min.js',
  'vendor/chart/chart.umd.min.js',
  'vendor/leaflet/leaflet.css',
  'vendor/leaflet/leaflet.js',
  'vendor/leaflet/images/layers.png',
  'vendor/leaflet/images/layers-2x.png',
  'vendor/leaflet/images/marker-icon.png',
  'vendor/leaflet/images/marker-icon-2x.png',
  'vendor/leaflet/images/marker-shadow.png',
  'vendor/fontawesome/css/all.min.css',
  'vendor/fontawesome/webfonts/fa-solid-900.woff2',
  'vendor/fontawesome/webfonts/fa-regular-400.woff2',
  'vendor/fontawesome/webfonts/fa-brands-400.woff2',
].map(path => new URL(path, APP_ROOT).href);

self.addEventListener('install', event => {
  event.waitUntil((async () => {
    const existed = (await caches.keys()).includes(CACHE_NAME);
    const cache = await caches.open(CACHE_NAME);
    try {
      // A partial shell must never replace the previous working version.
      await cache.addAll(SHELL_FILES);
    } catch (error) {
      if (!existed) await caches.delete(CACHE_NAME);
      throw error;
    }
  })());
});

self.addEventListener('message', event => {
  if (event.data?.type === 'ACTIVATE_UPDATE') self.skipWaiting();
});

self.addEventListener('activate', event => {
  event.waitUntil((async () => {
    const keys = await caches.keys();
    await Promise.all(keys.filter(key => key.startsWith('swk-app-shell-') && key !== CACHE_NAME).map(key => caches.delete(key)));
    await self.clients.claim();
  })());
});

self.addEventListener('fetch', event => {
  const request = event.request;
  if (request.method !== 'GET') return;
  const url = new URL(request.url);
  // Never persist API responses, bearer-authenticated data, or private report photos.
  if (url.pathname.includes('/api/') || request.headers.has('Authorization')) return;
  const staticAsset = ['script', 'style', 'font', 'image'].includes(request.destination);
  if (!staticAsset && request.mode !== 'navigate') return;
  if (url.origin !== self.location.origin && !staticAsset) return;

  event.respondWith((async () => {
    const cache = await caches.open(CACHE_NAME);
    const cached = await cache.match(request, { ignoreSearch: request.mode === 'navigate' });
    try {
      const response = await fetch(request);
      if (!response.ok && cached) return cached;
      if (response.ok || response.type === 'opaque') cache.put(request, response.clone()).catch(() => { });
      return response;
    } catch {
      if (cached) return cached;
      if (request.mode === 'navigate') {
        return new Response('This page is not available offline. Reconnect and try again.', {
          status: 503, headers: { 'Content-Type': 'text/plain; charset=utf-8' },
        });
      }
      return new Response('', { status: 503, statusText: 'Offline' });
    }
  })());
});

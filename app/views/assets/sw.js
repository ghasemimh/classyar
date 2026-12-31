/* کلاسیار (3.17.0): فقط فایل‌های ایستای نسخه‌دار و فونت‌ها کش می‌شوند؛ هیچ صفحه یا پاسخ شخصی ذخیره نمی‌شود. */
/* محل فایل: app/views/assets/sw.js؛ آدرس عمومی: <ریشهٔ سایت>/sw.js (rewrite در .htaccess). */
'use strict';
var CACHE = 'classyar-static-v1';
var ASSETS = new URL('app/views/assets/', self.registration.scope).pathname;
var OFFLINE = '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>آفلاین</title>'
  + '<body style="font-family:system-ui,Tahoma,sans-serif;text-align:center;padding:3rem 1rem"><h1>اتصال برقرار نیست</h1><p>اینترنت را بررسی کنید و دوباره تلاش کنید.</p><p><a href="">تلاش دوباره</a></p>';

self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) {
  e.waitUntil(caches.keys().then(function (keys) {
    return Promise.all(keys.filter(function (k) { return k.indexOf('classyar-') === 0 && k !== CACHE; }).map(function (k) { return caches.delete(k); }));
  }).then(function () { return self.clients.claim(); }));
});

function store(req, res) {
  return caches.open(CACHE).then(function (c) {
    var path = new URL(req.url).pathname;
    return c.keys().then(function (keys) {
      return Promise.all(keys.filter(function (k) { return new URL(k.url).pathname === path; }).map(function (k) { return c.delete(k); }));
    }).then(function () { return c.put(req, res); });
  });
}

self.addEventListener('fetch', function (e) {
  var req = e.request;
  if (req.method !== 'GET') return;
  var url = new URL(req.url);
  if (url.origin !== self.location.origin) return;
  if (req.mode === 'navigate') {
    e.respondWith(fetch(req).catch(function () { return new Response(OFFLINE, { status: 503, headers: { 'Content-Type': 'text/html; charset=UTF-8' } }); }));
    return;
  }
  if (url.pathname.indexOf(ASSETS) !== 0 || !(url.searchParams.has('v') || /\.woff2$/.test(url.pathname))) return;
  e.respondWith(caches.match(req).then(function (hit) {
    return hit || fetch(req).then(function (res) {
      if (res.ok && res.type === 'basic') e.waitUntil(store(req, res.clone()).catch(function () {}));
      return res;
    });
  }));
});

// Service worker: lets the staff app install to the home screen and show push alerts.
var CACHE = 'staff-v1';
self.addEventListener('install', function (e) { self.skipWaiting(); });
self.addEventListener('activate', function (e) { e.waitUntil(self.clients.claim()); });
self.addEventListener('fetch', function (e) {
    // Network first; fall back to cache for the stylesheet and script so the shell opens offline.
    var url = new URL(e.request.url);
    if (e.request.method !== 'GET') return;
    if (url.pathname.indexOf('/css/') === 0 || url.pathname.indexOf('/js/') === 0) {
        e.respondWith(fetch(e.request).then(function (r) {
            var copy = r.clone(); caches.open(CACHE).then(function (c) { c.put(e.request, copy); }); return r;
        }).catch(function () { return caches.match(e.request); }));
    }
});
self.addEventListener('push', function (e) {
    var d = {}; try { d = e.data.json(); } catch (x) { d = { title: 'Hotel alert', body: e.data ? e.data.text() : '' }; }
    e.waitUntil(self.registration.showNotification(d.title || 'Hotel alert', { body: d.body || '', data: { url: d.url || '/staff' } }));
});
self.addEventListener('notificationclick', function (e) {
    e.notification.close();
    e.waitUntil(self.clients.openWindow((e.notification.data && e.notification.data.url) || '/staff'));
});

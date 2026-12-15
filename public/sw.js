// Layanan minimal untuk aplikasi mobile: memenuhi syarat pemasangan PWA dan menampilkan halaman luring saat tidak ada sinyal.
// Data (absen, gaji, laporan) sengaja tidak disimpan di cache.
const CACHE = 'kms-m-1';
const OFFLINE = '/offline.html';

self.addEventListener('install', (e) =>
    e.waitUntil(
        caches
            .open(CACHE)
            .then((c) => c.add(OFFLINE))
            .then(() => self.skipWaiting()),
    ),
);
self.addEventListener('activate', (e) =>
    e.waitUntil(
        caches
            .keys()
            .then((keys) =>
                Promise.all(
                    keys
                        .filter((k) => k !== CACHE)
                        .map((k) => caches.delete(k)),
                ),
            )
            .then(() => self.clients.claim()),
    ),
);
self.addEventListener('fetch', (e) => {
    if (e.request.mode === 'navigate') {
        e.respondWith(fetch(e.request).catch(() => caches.match(OFFLINE)));
    }
});

// Notifikasi push: tampilkan, lalu buka aplikasi pada tujuannya saat diketuk.
self.addEventListener('push', (e) => {
    let data = {};
    try {
        data = e.data ? e.data.json() : {};
    } catch {
        data = { body: e.data ? e.data.text() : '' };
    }
    e.waitUntil(
        self.registration.showNotification(data.title || 'KMS', {
            body: data.body || '',
            icon: '/images/pwa-192.png',
            badge: '/images/pwa-192.png',
            data: { url: data.url || '/' },
        }),
    );
});
self.addEventListener('notificationclick', (e) => {
    e.notification.close();
    const url = new URL(e.notification.data?.url || '/', self.location.origin)
        .href;
    e.waitUntil(
        self.clients
            .matchAll({ type: 'window', includeUncontrolled: true })
            .then((list) => {
                const open = list.find((c) => 'focus' in c);

                return open
                    ? open.navigate(url).then((c) => c?.focus())
                    : self.clients.openWindow(url);
            }),
    );
});

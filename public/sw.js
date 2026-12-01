var CACHE_NAME = 'spisak-pwa-v6';
var SHELL = ['/offline.html', '/manifest.json', '/assets/css/app.css', '/assets/js/app.js', '/assets/js/app-legacy.js', '/assets/images/logo.png', '/assets/images/pwa-icon-192.png', '/assets/images/pwa-icon-512.png'];
var DB_NAME = 'spisak-offline';
var STORE = 'attendance-queue';

self.addEventListener('install', function (event) {
    event.waitUntil(caches.open(CACHE_NAME).then(function (cache) {
        return cache.addAll(SHELL);
    }).then(function () {
        return self.skipWaiting();
    }));
});

self.addEventListener('activate', function (event) {
    event.waitUntil(caches.keys().then(function (keys) {
        return Promise.all(keys.filter(function (key) { return key !== CACHE_NAME; }).map(function (key) { return caches.delete(key); }));
    }).then(function () {
        return self.clients.claim();
    }));
});

self.addEventListener('fetch', function (event) {
    if (event.request.method !== 'GET' || new URL(event.request.url).origin !== self.location.origin) return;
    var url = new URL(event.request.url);
    if (url.pathname.indexOf('/assets/') === 0 || url.pathname === '/manifest.json') {
        event.respondWith(caches.match(event.request).then(function (cached) {
            if (cached) return cached;
            return fetch(event.request).then(function (response) {
                var copy = response.clone();
                caches.open(CACHE_NAME).then(function (cache) { return cache.put(event.request, copy); });
                return response;
            });
        }));
        return;
    }
    if (event.request.mode === 'navigate') {
        event.respondWith(fetch(event.request).catch(function () { return caches.match('/offline.html'); }));
    }
});

function openDb() {
    return new Promise(function (resolve, reject) {
        var request = indexedDB.open(DB_NAME, 1);
        request.onupgradeneeded = function () { request.result.createObjectStore(STORE, { keyPath: 'id', autoIncrement: true }); };
        request.onsuccess = function () { resolve(request.result); };
        request.onerror = function () { reject(request.error); };
    });
}

function readQueue() {
    return openDb().then(function (db) {
        return new Promise(function (resolve, reject) {
            var transaction = db.transaction(STORE, 'readonly');
            var request = transaction.objectStore(STORE).getAll();
            request.onsuccess = function () { resolve(request.result); };
            request.onerror = function () { reject(request.error); };
        });
    });
}

function removeItem(id) {
    return openDb().then(function (db) {
        return new Promise(function (resolve, reject) {
            var transaction = db.transaction(STORE, 'readwrite');
            transaction.objectStore(STORE).delete(id);
            transaction.oncomplete = resolve;
            transaction.onerror = function () { reject(transaction.error); };
        });
    });
}

function encodeForm(payload) {
    var parts = [];
    Object.keys(payload).forEach(function (key) {
        parts.push(encodeURIComponent(key) + '=' + encodeURIComponent(payload[key] == null ? '' : payload[key]));
    });
    return parts.join('&');
}

function syncQueue() {
    return readQueue().then(function (items) {
        return items.reduce(function (sequence, item) {
            return sequence.then(function () {
                return fetch(item.url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Spisak-Offline-Sync': '1' },
                    body: encodeForm(item.payload)
                }).then(function (response) {
                    if (!response.ok) throw new Error('Synchronisation refusée');
                    return removeItem(item.id);
                });
            });
        }, Promise.resolve());
    });
}

self.addEventListener('sync', function (event) {
    if (event.tag === 'spisak-attendance-sync') event.waitUntil(syncQueue());
});
self.addEventListener('message', function (event) {
    if (event.data && event.data.type === 'SYNC_OFFLINE_ATTENDANCE') event.waitUntil(syncQueue());
});

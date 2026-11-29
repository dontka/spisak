const CACHE_NAME = 'spisak-pwa-v2';
const SHELL = ['/offline.html', '/manifest.json', '/assets/css/app.css', '/assets/js/app.js', '/assets/images/logo.png', '/assets/images/pwa-icon-192.png', '/assets/images/pwa-icon-512.png'];
const DB_NAME = 'spisak-offline';
const STORE = 'attendance-queue';

self.addEventListener('install', event => event.waitUntil(caches.open(CACHE_NAME).then(cache => cache.addAll(SHELL)).then(() => self.skipWaiting())));
self.addEventListener('activate', event => event.waitUntil(caches.keys().then(keys => Promise.all(keys.filter(key => key !== CACHE_NAME).map(key => caches.delete(key)))).then(() => self.clients.claim())));
self.addEventListener('fetch', event => {
    if (event.request.method !== 'GET' || new URL(event.request.url).origin !== self.location.origin) return;
    const url = new URL(event.request.url);
    if (url.pathname.startsWith('/assets/') || url.pathname === '/manifest.json') {
        event.respondWith(caches.match(event.request).then(cached => cached || fetch(event.request).then(response => { const copy = response.clone(); caches.open(CACHE_NAME).then(cache => cache.put(event.request, copy)); return response; })));
        return;
    }
    if (event.request.mode === 'navigate') event.respondWith(fetch(event.request).catch(() => caches.match('/offline.html')));
});

function openDb() { return new Promise((resolve, reject) => { const request = indexedDB.open(DB_NAME, 1); request.onupgradeneeded = () => request.result.createObjectStore(STORE, { keyPath: 'id', autoIncrement: true }); request.onsuccess = () => resolve(request.result); request.onerror = () => reject(request.error); }); }
async function readQueue() { const db = await openDb(); return new Promise((resolve, reject) => { const tx = db.transaction(STORE, 'readonly'); const request = tx.objectStore(STORE).getAll(); request.onsuccess = () => resolve(request.result); request.onerror = () => reject(request.error); }); }
async function removeItem(id) { const db = await openDb(); return new Promise((resolve, reject) => { const tx = db.transaction(STORE, 'readwrite'); tx.objectStore(STORE).delete(id); tx.oncomplete = resolve; tx.onerror = () => reject(tx.error); }); }
async function syncQueue() { for (const item of await readQueue()) { try { const response = await fetch(item.url, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Spisak-Offline-Sync': '1' }, body: new URLSearchParams(item.payload) }); if (response.ok) await removeItem(item.id); } catch (error) { break; } } }
self.addEventListener('sync', event => { if (event.tag === 'spisak-attendance-sync') event.waitUntil(syncQueue()); });
self.addEventListener('message', event => { if (event.data?.type === 'SYNC_OFFLINE_ATTENDANCE') event.waitUntil(syncQueue()); });
